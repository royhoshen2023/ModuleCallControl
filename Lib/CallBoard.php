<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\Lib;

/**
 * Turns unfinished CDR rows and the live channel list into calls. Has no dependencies on the PBX.
 *
 * CDR rows know who talks to whom, the channel list knows what is alive right now and which channels
 * share a bridge. A row is shown only when both agree.
 */
final class CallBoard
{
    public const string STATE_TALKING = 'talking';
    public const string STATE_RINGING = 'ringing';
    public const string STATE_WAITING = 'waiting';

    /** @var array<string, array<string, string>> Channel name => CoreShowChannel event */
    private array $channels = [];

    /**
     * @param array<int, array<string, mixed>> $rows       Unfinished CDR rows.
     * @param array<int, array<string, string>> $channels  CoreShowChannel events.
     * @param array<string, string> $names                 Internal number => employee name.
     */
    public function __construct(
        private readonly array $rows,
        array $channels,
        private readonly array $names,
        private readonly int $now,
    ) {
        foreach ($channels as $channel) {
            if (!empty($channel['Channel'])) {
                $this->channels[$channel['Channel']] = $channel;
            }
        }
    }

    /**
     * @return array<string, array<string, mixed>> Call id => call. The keys src_chan and dst_chan are internal.
     */
    public function calls(): array
    {
        $talking = [];
        $ringing = [];
        $waiting = [];
        $busyIds = [];

        foreach ($this->rows as $row) {
            $state = $this->rowState($row);
            if ($state === null) {
                continue;
            }
            $linkedId = (string)$row['linkedid'];
            if ($state === self::STATE_TALKING) {
                $talking[] = $this->makeCall($row, $state);
                $busyIds[$linkedId] = true;
            } elseif ($state === self::STATE_RINGING) {
                $busyIds[$linkedId] = true;
                // One caller may ring several phones at once (a queue): that is one call.
                $key = $linkedId . '|' . $row['src_chan'];
                $ringing[$key] ??= $this->makeCall($row, $state);
                $ringing[$key]['ringing'][] = $this->party($row, 'dst');
            } else {
                $waiting[$linkedId] = $this->makeCall($row, $state);
            }
        }

        $calls = [];
        $all   = array_merge($talking, array_values($ringing), array_values(array_diff_key($waiting, $busyIds)));
        foreach ($all as $call) {
            $calls[$call['id']] = $call;
        }
        $this->attachSupervisors($calls);

        return $calls;
    }

    /**
     * @return array<string, array{extension: string, mode: string, target: string}> Channel name => supervisor
     */
    public function supervisors(): array
    {
        $result = [];
        foreach ($this->channels as $name => $channel) {
            $mode = Dialplan::MONITOR_CONTEXTS[$channel['Context'] ?? ''] ?? null;
            if ($mode === null || strcasecmp($channel['Application'] ?? '', 'ChanSpy') !== 0) {
                continue;
            }
            $result[$name] = [
                'extension' => (string)($channel['Exten'] ?? ''),
                'mode'      => $mode,
                'target'    => explode(',', $channel['ApplicationData'] ?? '')[0],
            ];
        }

        return $result;
    }

    public function uniqueId(string $channel): string
    {
        return $this->channels[$channel]['Uniqueid'] ?? '';
    }

    /**
     * The channel in the same two-party bridge, or '' when there is no such single channel.
     */
    public function bridgePeer(string $channel): string
    {
        $bridge = $this->channels[$channel]['BridgeId'] ?? '';
        if ($bridge === '') {
            return '';
        }
        $peers = [];
        foreach ($this->channels as $name => $data) {
            if ($name !== $channel && ($data['BridgeId'] ?? '') === $bridge) {
                $peers[] = $name;
            }
        }

        return count($peers) === 1 ? $peers[0] : '';
    }

    /**
     * True while the phone of the extension is being called by an AMI originate.
     */
    public function isBeingCalled(string $extension): bool
    {
        foreach (array_keys($this->channels) as $name) {
            if (str_starts_with((string)$name, "Local/$extension@internal-originate-")) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function rowState(array $row): ?string
    {
        $src = (string)($row['src_chan'] ?? '');
        $dst = (string)($row['dst_chan'] ?? '');
        if (($row['appname'] ?? '') === 'originate' || !isset($this->channels[$src])) {
            return null;
        }
        // "Queue:200", "App:300", "MeetMe:400": the caller is inside a service, not on a phone.
        if (preg_match('~^[A-Za-z]+:~', $dst) === 1) {
            return self::STATE_WAITING;
        }
        if ($dst !== '' && !isset($this->channels[$dst])) {
            return null;
        }

        return $dst !== '' && !empty($row['answer']) ? self::STATE_TALKING : self::STATE_RINGING;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function makeCall(array $row, string $state): array
    {
        $src   = $this->party($row, 'src');
        $dst   = $this->party($row, 'dst');
        $since = $state === self::STATE_TALKING ? (string)$row['answer'] : (string)($row['start'] ?? '');
        $time  = strtotime($since);

        return [
            // The id is part of a REST address, and UNIQUEID may contain a channel name: "..._PJSIP/201-00000107".
            // The web server decodes %2F before routing, so a slash never reaches the action.
            'id'          => (string)preg_replace('/[^A-Za-z0-9._-]/', '-', (string)$row['UNIQUEID']),
            'state'       => $state,
            'seconds'     => $time === false ? 0 : max(0, $this->now - $time),
            'src'         => $src,
            'dst'         => $dst,
            'did'         => (string)($row['did'] ?? ''),
            'ringing'     => [],
            'supervisors' => [],
            'src_chan'    => (string)$row['src_chan'],
            'dst_chan'    => (string)$row['dst_chan'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{number: string, name: string, internal: bool}
     */
    private function party(array $row, string $side): array
    {
        $number = (string)($row[$side . '_num'] ?? '');

        return [
            'number'   => $number,
            'name'     => $this->names[$number] ?? (string)($row[$side . '_name'] ?? ''),
            'internal' => isset($this->names[$number]),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $calls
     */
    private function attachSupervisors(array &$calls): void
    {
        foreach ($this->supervisors() as $supervisor) {
            foreach ($calls as &$call) {
                $targets = [$this->uniqueId($call['src_chan']), $this->uniqueId($call['dst_chan'])];
                if ($call['state'] === self::STATE_TALKING && in_array($supervisor['target'], $targets, true)) {
                    $call['supervisors'][] = [
                        'extension' => $supervisor['extension'],
                        'name'      => $this->names[$supervisor['extension']] ?? '',
                        'mode'      => $supervisor['mode'],
                    ];
                }
            }
            unset($call);
        }
    }
}
