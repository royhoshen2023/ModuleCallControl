<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\Lib;

use MikoPBX\Common\Models\Extensions;
use MikoPBX\Common\Providers\CDRDatabaseProvider;
use MikoPBX\Core\Asterisk\AsteriskManager;
use MikoPBX\Core\System\SystemMessages;
use MikoPBX\Core\System\Util;

/**
 * Reads the live calls and acts on them through AMI.
 */
class CallControlMain
{
    private const string INTERNAL_TRANSFER_CONTEXT = 'internal-transfer';

    /** Types an active call can be transferred to. */
    private const array DESTINATION_TYPES = [
        Extensions::TYPE_QUEUE,
        Extensions::TYPE_IVR_MENU,
        Extensions::TYPE_CONFERENCE,
    ];

    private readonly AsteriskManager $ami;

    /** @var array<string, string>|null */
    private ?array $names = null;

    public function __construct(?AsteriskManager $ami = null)
    {
        $this->ami = $ami ?? Util::getAstManager('off');
    }

    /**
     * Everything the switchboard draws.
     *
     * @return array{calls: list<array<string, mixed>>, extensions: list<array<string, string>>,
     *               destinations: list<array<string, string>>}
     */
    public function getBoard(): array
    {
        $calls = [];
        foreach ($this->loadBoard()->calls() as $call) {
            unset($call['src_chan'], $call['dst_chan']);
            $calls[] = $call;
        }

        $statuses   = $this->phoneStatuses();
        $extensions = [];
        foreach ($this->employeeNames() as $number => $name) {
            $number       = (string)$number;
            $extensions[] = [
                'number' => $number,
                'name'   => $name,
                'status' => $statuses[$number] ?? 'offline',
            ];
        }

        $destinations = [];
        foreach ($this->findExtensions(self::DESTINATION_TYPES) as $row) {
            $destinations[] = [
                'number' => (string)$row['number'],
                'name'   => (string)$row['callerid'],
                'type'   => strtolower(explode(' ', (string)$row['type'])[0]),
            ];
        }

        return ['calls' => $calls, 'extensions' => $extensions, 'destinations' => $destinations];
    }

    /**
     * Rings the supervisor's phone and connects it to the call. When the supervisor is already on
     * a call through this module, only the mode or the target changes and the phone does not ring again.
     *
     * @return array{status: string} "ringing" or "switched"
     */
    public function monitor(string $callId, string $mode, string $extension, string $actor): array
    {
        $names = $this->employeeNames();
        if (!isset($names[$extension])) {
            throw new CallControlException('module_call_control_ErrorSelectPhone', 422);
        }
        $board = $this->loadBoard();
        $call  = $this->talkingCall($board, $callId);
        if (in_array($extension, [$call['src']['number'], $call['dst']['number']], true)) {
            throw new CallControlException('module_call_control_ErrorOwnCall', 409);
        }

        // The caller's channel survives a transfer of the caller, so the supervisor stays with them.
        $target  = $board->uniqueId($call['src_chan']);
        $context = Dialplan::monitorContext($mode);
        $current = $this->supervisorChannel($board, $extension);

        if ($current !== null) {
            $this->ami->SetVar($current, Dialplan::TARGET_VARIABLE, $target);
            $this->expectSuccess($this->ami->sendRequestTimeout('Redirect', [
                'Channel'  => $current,
                'Context'  => $context,
                'Exten'    => $extension,
                'Priority' => '1',
            ]));
            $this->audit("$mode (switched)", $call, "by phone $extension", $actor);
            return ['status' => 'switched'];
        }

        if (($this->phoneStatuses()[$extension] ?? 'offline') === 'offline') {
            throw new CallControlException('module_call_control_ErrorPhoneOffline', 409);
        }
        if ($board->isBeingCalled($extension)) {
            throw new CallControlException('module_call_control_ErrorPhoneRinging', 409);
        }

        // [internal-originate] calls every device of the extension and shows pt1c_cid as the caller.
        $callerNumber = preg_replace('/[^0-9*#+]/', '', $call['src']['number']);
        $this->expectSuccess($this->ami->sendRequestTimeout('Originate', [
            'Channel'  => "Local/$extension@internal-originate",
            'Context'  => $context,
            'Exten'    => $extension,
            'Priority' => '1',
            'Timeout'  => '30000',
            'Async'    => 'true',
            'Variable' => implode(',', [
                "pt1c_cid=$callerNumber",
                'origCidName=' . ucfirst($mode) . " $callerNumber",
                'ALLOW_MULTY_ANSWER=1',
                Dialplan::TARGET_VARIABLE . "=$target",
            ]),
        ]));
        $this->audit($mode, $call, "by phone $extension", $actor);

        return ['status' => 'ringing'];
    }

    /**
     * Blind transfer: one party goes to $number, the other one is disconnected.
     *
     * BlindTransfer drops the given channel and moves its bridge peer, exactly as if the dropped phone
     * had pressed "transfer". The core then logs the transfer and brings the call back on no answer.
     *
     * @param string $party Who is moved: "src" or "dst".
     */
    public function transfer(string $callId, string $party, string $number, string $actor): void
    {
        if (!in_array($party, ['src', 'dst'], true) || preg_match('/^[0-9*#+]{1,32}$/D', $number) !== 1) {
            throw new CallControlException('module_call_control_ErrorBadNumber', 422);
        }
        $board = $this->loadBoard();
        $call  = $this->talkingCall($board, $callId);
        if (in_array($number, [$call['src']['number'], $call['dst']['number']], true)) {
            throw new CallControlException('module_call_control_ErrorSameNumber', 422);
        }

        $moved   = $call[$party . '_chan'];
        $dropped = $board->bridgePeer($moved);
        if ($dropped === '') {
            throw new CallControlException('module_call_control_ErrorCannotTransfer', 409);
        }

        $isInside = $this->ami->GetVar(
            $moved,
            'DIALPLAN_EXISTS(' . self::INTERNAL_TRANSFER_CONTEXT . ",$number,1)",
            null,
            false
        ) === '1';
        $this->expectSuccess($this->ami->sendRequestTimeout('BlindTransfer', [
            'Channel' => $dropped,
            'Context' => $isInside ? self::INTERNAL_TRANSFER_CONTEXT : Dialplan::OUTSIDE_TRANSFER_CONTEXT,
            'Exten'   => $number,
        ]));
        $this->audit('transfer', $call, "{$call[$party]['number']} to $number", $actor);
    }

    private function loadBoard(): CallBoard
    {
        $rows = CDRDatabaseProvider::getCdr([
            'endtime=""',
            'order'       => 'id',
            'columns'     => 'UNIQUEID,linkedid,start,answer,src_chan,dst_chan,src_num,src_name,'
                . 'dst_num,dst_name,did,appname',
            'miko_tmp_db' => true,
            'limit'       => 2000,
        ]);
        $response = $this->ami->sendRequestTimeout('CoreShowChannels');

        return new CallBoard(
            $rows,
            $response['data']['CoreShowChannel'] ?? [],
            $this->employeeNames(),
            time()
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function talkingCall(CallBoard $board, string $callId): array
    {
        $call = $board->calls()[$callId] ?? null;
        if ($call === null) {
            throw new CallControlException('module_call_control_ErrorCallEnded', 404);
        }
        if ($call['state'] !== CallBoard::STATE_TALKING) {
            throw new CallControlException('module_call_control_ErrorNotAnswered', 409);
        }

        return $call;
    }

    private function supervisorChannel(CallBoard $board, string $extension): ?string
    {
        foreach ($board->supervisors() as $channel => $supervisor) {
            if ($supervisor['extension'] === $extension) {
                return (string)$channel;
            }
        }

        return null;
    }

    /**
     * @return array<string, string> Number => idle, ringing, busy or offline
     */
    private function phoneStatuses(): array
    {
        $map = [
            'Not in use' => 'idle',
            'Ringing'    => 'ringing',
            'In use'     => 'busy',
            'Busy'       => 'busy',
            'On Hold'    => 'busy',
            'Ring+Inuse' => 'busy',
        ];
        $rank   = ['offline' => 0, 'idle' => 1, 'ringing' => 2, 'busy' => 3];
        $result = [];
        $response = $this->ami->sendRequestTimeout('PJSIPShowEndpoints');
        foreach ($response['data']['EndpointList'] ?? [] as $endpoint) {
            // One extension may have several endpoints: 101, 101-WS, 101-TLS.
            $number = (string)preg_replace('/-(WS|TLS)$/', '', (string)($endpoint['ObjectName'] ?? ''));
            $status = $map[$endpoint['DeviceState'] ?? ''] ?? 'offline';
            if ($rank[$status] >= $rank[$result[$number] ?? 'offline']) {
                $result[$number] = $status;
            }
        }

        return $result;
    }

    /**
     * @return array<string, string> Number => name
     */
    private function employeeNames(): array
    {
        if ($this->names === null) {
            $this->names = [];
            foreach ($this->findExtensions([Extensions::TYPE_SIP]) as $row) {
                $this->names[(string)$row['number']] = (string)$row['callerid'];
            }
        }

        return $this->names;
    }

    /**
     * @param list<string> $types
     * @return array<int, array<string, mixed>>
     */
    private function findExtensions(array $types): array
    {
        return Extensions::find([
            'conditions' => '[type] IN ({types:array})',
            'bind'       => ['types' => $types],
            'columns'    => '[number], [callerid], [type]',
            'order'      => '[number]',
        ])->toArray();
    }

    /**
     * @param array<string, mixed> $response
     */
    private function expectSuccess(array $response): void
    {
        if (($response['Response'] ?? '') !== 'Success') {
            SystemMessages::sysLogMsg(
                'ModuleCallControl',
                'Asterisk refused the request: ' . ($response['Message'] ?? 'no answer'),
                LOG_WARNING
            );
            throw new CallControlException('module_call_control_ErrorAsterisk', 502);
        }
    }

    /**
     * Who listened to, joined or moved which call goes to the system log.
     *
     * @param array<string, mixed> $call
     */
    private function audit(string $action, array $call, string $details, string $actor): void
    {
        SystemMessages::sysLogMsg(
            'ModuleCallControl',
            "$action: call {$call['src']['number']} - {$call['dst']['number']} ({$call['id']}), $details, user $actor",
            LOG_NOTICE
        );
    }
}
