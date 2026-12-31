<?php

/**
 * Tests without a PBX: the core classes are replaced by small stand-ins.
 *
 * php tests/run.php
 */

declare(strict_types=1);

namespace MikoPBX\Common\Models {
    class Extensions
    {
        public const string TYPE_SIP = 'SIP';
        public const string TYPE_QUEUE = 'QUEUE';
        public const string TYPE_IVR_MENU = 'IVR MENU';
        public const string TYPE_CONFERENCE = 'CONFERENCE';

        public static function find(array $query): \ArrayObject
        {
            $all = [
                ['number' => '100', 'callerid' => 'Anna Admin', 'type' => 'SIP'],
                ['number' => '101', 'callerid' => 'Ben Sales', 'type' => 'SIP'],
                ['number' => '102', 'callerid' => 'Cara Support', 'type' => 'SIP'],
                ['number' => '103', 'callerid' => 'Dan Away', 'type' => 'SIP'],
                ['number' => '200', 'callerid' => 'Support line', 'type' => 'QUEUE'],
                ['number' => '300', 'callerid' => 'Main menu', 'type' => 'IVR MENU'],
            ];
            $rows = array_values(array_filter($all, fn($r) => in_array($r['type'], $query['bind']['types'], true)));
            return new class ($rows) extends \ArrayObject {
                public function toArray(): array
                {
                    return $this->getArrayCopy();
                }
            };
        }
    }
}

namespace MikoPBX\Common\Providers {
    class CDRDatabaseProvider
    {
        public static array $rows = [];

        public static function getCdr(array $filter): array
        {
            return self::$rows;
        }
    }
}

namespace MikoPBX\Core\Asterisk {
    class AsteriskManager
    {
        public array $sent = [];
        public array $channels = [];
        public string $answer = 'Success';

        public function sendRequestTimeout(string $action, array $parameters = []): array
        {
            if ($action === 'CoreShowChannels') {
                return ['data' => ['CoreShowChannel' => $this->channels]];
            }
            if ($action === 'PJSIPShowEndpoints') {
                return ['data' => ['EndpointList' => [
                    ['ObjectName' => '100', 'DeviceState' => 'Unavailable'],
                    ['ObjectName' => '100-WS', 'DeviceState' => 'Not in use'],
                    ['ObjectName' => '101', 'DeviceState' => 'In use'],
                    ['ObjectName' => '102', 'DeviceState' => 'Not in use'],
                    ['ObjectName' => '103', 'DeviceState' => 'Unavailable'],
                ]]];
            }
            $this->sent[] = [$action, $parameters];
            return ['Response' => $this->answer];
        }

        public function SetVar(string $channel, string $variable, string $value): array
        {
            $this->sent[] = ['SetVar', [$channel, $variable, $value]];
            return ['Response' => 'Success'];
        }

        public function GetVar(string $channel, string $variable, ?string $id = null, bool $array = true): string
        {
            preg_match('/internal-transfer,([^,]+),1/', $variable, $match);
            return in_array($match[1] ?? '', ['100', '101', '102', '103', '200', '300'], true) ? '1' : '';
        }
    }
}

namespace MikoPBX\Core\System {
    class SystemMessages
    {
        public static array $log = [];

        public static function sysLogMsg(string $ident, string $message, int $level): void
        {
            self::$log[] = $message;
        }
    }

    class Util
    {
    }
}

namespace {
    use MikoPBX\Common\Providers\CDRDatabaseProvider;
    use MikoPBX\Core\Asterisk\AsteriskManager;
    use MikoPBX\Core\System\SystemMessages;
    use Modules\ModuleCallControl\Lib\CallControlException;
    use Modules\ModuleCallControl\Lib\CallControlMain;
    use Modules\ModuleCallControl\Lib\Dialplan;

    foreach (['Dialplan', 'CallControlException', 'CallBoard', 'CallControlMain'] as $class) {
        require __DIR__ . "/../Lib/$class.php";
    }

    $passed = 0;
    $failed = 0;
    function check(string $title, mixed $expected, mixed $actual): void
    {
        global $passed, $failed;
        if ($expected === $actual) {
            $passed++;
            return;
        }
        $failed++;
        echo "FAIL: $title\n  expected " . json_encode($expected) . "\n  actual   " . json_encode($actual) . "\n";
    }
    function refusal(callable $action): string
    {
        try {
            $action();
        } catch (CallControlException $e) {
            return $e->getCode() . ' ' . str_replace('module_call_control_', '', $e->getMessage());
        }
        return 'no refusal';
    }
    function channel(string $name, string $id, string $bridge = '', array $more = []): array
    {
        return ['Channel' => $name, 'Uniqueid' => $id, 'BridgeId' => $bridge] + $more;
    }
    function row(string $id, string $linked, string $src, string $dst, array $more = []): array
    {
        return $more + [
            'UNIQUEID' => $id, 'linkedid' => $linked, 'src_chan' => $src, 'dst_chan' => $dst,
            'start' => date('Y-m-d H:i:s', time() - 70) . '.100', 'answer' => '', 'src_name' => '', 'dst_name' => '',
            'did' => '', 'appname' => '',
        ];
    }
    $answered = ['answer' => date('Y-m-d H:i:s', time() - 60) . '.500'];

    // An outside caller talks to 101; another one waits for a queue where 102 and 103 ring;
    // a third one is in a menu; a fourth one reached 102 through a queue (Local channels in between).
    CDRDatabaseProvider::$rows = [
        row('a.1_x', 'a.1', 'PJSIP/trunk-01', 'PJSIP/101-02', $answered + ['src_num' => '+15550001', 'dst_num' => '101']),
        row('b.0_q', 'b.1', 'PJSIP/trunk-03', 'Queue:200', ['src_num' => '5550002', 'dst_num' => '200']),
        row('b.1_x', 'b.1', 'PJSIP/trunk-03', 'PJSIP/102-04', ['src_num' => '5550002', 'dst_num' => '102']),
        row('b.2_x', 'b.1', 'PJSIP/trunk-03', 'PJSIP/103-05', ['src_num' => '5550002', 'dst_num' => '103']),
        row('c.1_x', 'c.1', 'PJSIP/trunk-06', 'App:300', $answered + ['src_num' => '5550003', 'dst_num' => '300']),
        row('d.1_x', 'd.1', 'PJSIP/trunk-07', 'PJSIP/102-10', $answered + ['src_num' => '5550004', 'dst_num' => '102']),
        row('e.1_x', 'e.1', 'PJSIP/gone-01', 'PJSIP/gone-02', $answered + ['src_num' => '1', 'dst_num' => '2']),
        row('f.1_x', 'f.1', 'PJSIP/trunk-01', '', ['src_num' => '100', 'dst_num' => '1', 'appname' => 'originate']),
    ];
    $live = [
        channel('PJSIP/trunk-01', 'a.1', 'B1'),
        channel('PJSIP/101-02', 'a.2', 'B1'),
        channel('PJSIP/trunk-03', 'b.1'),
        channel('PJSIP/102-04', 'b.2'),
        channel('PJSIP/103-05', 'b.3'),
        channel('PJSIP/trunk-06', 'c.1'),
        channel('PJSIP/trunk-07', 'd.1', 'B2'),
        channel('Local/102@internal-08;1', 'd.2', 'B2'),
        channel('Local/102@internal-08;2', 'd.3', 'B3'),
        channel('PJSIP/102-10', 'd.4', 'B3'),
    ];
    $start = function (array $extra = []) use ($live): array {
        $ami = new AsteriskManager();
        $ami->channels = array_merge($live, $extra);
        return [new CallControlMain($ami), $ami];
    };

    // Board
    [$main] = $start();
    $board  = $main->getBoard();
    $calls  = array_column($board['calls'], null, 'id');
    check('which calls are shown', ['a.1_x', 'd.1_x', 'b.1_x', 'c.1_x'], array_keys($calls));
    check('states', ['talking', 'talking', 'ringing', 'waiting'], array_column($board['calls'], 'state'));
    check('talk time counts from the answer', true, abs($calls['a.1_x']['seconds'] - 60) <= 1);
    check('ring time counts from the start', true, abs($calls['b.1_x']['seconds'] - 70) <= 1);
    check('queue rings two phones', ['102', '103'], array_column($calls['b.1_x']['ringing'], 'number'));
    check('employee name', ['number' => '101', 'name' => 'Ben Sales', 'internal' => true], $calls['a.1_x']['dst']);
    check('outside caller', false, $calls['a.1_x']['src']['internal']);
    check('channel names stay inside', false, isset($calls['a.1_x']['src_chan']));
    check('phone status, best device wins', ['idle', 'busy', 'idle', 'offline'], array_column($board['extensions'], 'status'));
    check('destinations', ['queue', 'ivr'], array_column($board['destinations'], 'type'));

    // Listen and join
    [$main, $ami] = $start();
    check('listen rings the phone', ['status' => 'ringing'], $main->monitor('a.1_x', 'listen', '100', 'admin'));
    [$action, $sent] = $ami->sent[0];
    check('originate', 'Originate', $action);
    check('originate phone', 'Local/100@internal-originate', $sent['Channel']);
    check('originate context', 'module-call-control-listen', $sent['Context']);
    check('target is the caller', true, str_contains($sent['Variable'], 'CALL_CONTROL_TARGET=a.1'));
    check('listening is logged', true, str_contains(end(SystemMessages::$log), 'listen: call +15550001 - 101'));

    $spy = channel('Local/100@internal-originate-11;1', 'z.1', '', [
        'Context' => 'module-call-control-listen', 'Exten' => '100',
        'Application' => 'ChanSpy', 'ApplicationData' => 'a.1,quES',
    ]);
    [$main, $ami] = $start([$spy]);
    $calls = array_column($main->getBoard()['calls'], null, 'id');
    check('supervisor is shown', [['extension' => '100', 'name' => 'Anna Admin', 'mode' => 'listen']], $calls['a.1_x']['supervisors']);
    check('supervisor is only on that call', [], $calls['d.1_x']['supervisors']);
    check('join keeps the phone connected', ['status' => 'switched'], $main->monitor('a.1_x', 'join', '100', 'admin'));
    check('join sets the target, then redirects', ['SetVar', 'Redirect'], array_column($ami->sent, 0));
    check('join context', 'module-call-control-join', $ami->sent[1][1]['Context']);

    [$main, $ami] = $start([channel('Local/100@internal-originate-12;1', 'z.2')]);
    check('no second ring', '409 ErrorPhoneRinging', refusal(fn() => $main->monitor('a.1_x', 'listen', '100', 'u')));
    [$main, $ami] = $start();
    check('unknown phone', '422 ErrorSelectPhone', refusal(fn() => $main->monitor('a.1_x', 'listen', '999', 'u')));
    check('phone is a number, not AMI text', '422 ErrorSelectPhone', refusal(fn() => $main->monitor('a.1_x', 'listen', "100\r\nAction: X", 'u')));
    check('offline phone', '409 ErrorPhoneOffline', refusal(fn() => $main->monitor('a.1_x', 'listen', '103', 'u')));
    check('own call', '409 ErrorOwnCall', refusal(fn() => $main->monitor('a.1_x', 'listen', '101', 'u')));
    check('ringing call', '409 ErrorNotAnswered', refusal(fn() => $main->monitor('b.1_x', 'listen', '100', 'u')));
    check('ended call', '404 ErrorCallEnded', refusal(fn() => $main->monitor('e.1_x', 'listen', '100', 'u')));
    check('refusals send nothing', [], $ami->sent);

    // Transfer
    [$main, $ami] = $start();
    $main->transfer('a.1_x', 'src', '102', 'admin');
    check('transfer the caller: the employee is dropped', [['BlindTransfer', [
        'Channel' => 'PJSIP/101-02', 'Context' => 'internal-transfer', 'Exten' => '102',
    ]]], $ami->sent);
    [$main, $ami] = $start();
    $main->transfer('a.1_x', 'dst', '102', 'admin');
    check('transfer the employee: the caller is dropped', 'PJSIP/trunk-01', $ami->sent[0][1]['Channel']);
    [$main, $ami] = $start();
    $main->transfer('d.1_x', 'src', '101', 'admin');
    check('queue call: the bridge neighbour is dropped', 'Local/102@internal-08;1', $ami->sent[0][1]['Channel']);
    [$main, $ami] = $start();
    $main->transfer('a.1_x', 'src', '+4420', 'admin');
    check('outside number', Dialplan::OUTSIDE_TRANSFER_CONTEXT, $ami->sent[0][1]['Context']);

    [$main, $ami] = $start();
    check('bad number', '422 ErrorBadNumber', refusal(fn() => $main->transfer('a.1_x', 'src', "102\r\n", 'u')));
    check('bad party', '422 ErrorBadNumber', refusal(fn() => $main->transfer('a.1_x', 'both', '102', 'u')));
    check('same number', '422 ErrorSameNumber', refusal(fn() => $main->transfer('a.1_x', 'src', '101', 'u')));
    check('ringing call', '409 ErrorNotAnswered', refusal(fn() => $main->transfer('b.1_x', 'src', '101', 'u')));
    [$main, $ami] = $start([channel('PJSIP/104-20', 'a.9', 'B1')]);
    check('three people in the bridge', '409 ErrorCannotTransfer', refusal(fn() => $main->transfer('a.1_x', 'src', '102', 'u')));
    [$main, $ami] = $start();
    $ami->answer = 'Error';
    check('Asterisk refuses', '502 ErrorAsterisk', refusal(fn() => $main->transfer('a.1_x', 'src', '102', 'u')));

    // A real PBX puts the channel name into UNIQUEID. The core routes on the decoded path with [^/:]+ as the id.
    CDRDatabaseProvider::$rows[0]['UNIQUEID'] = 'mikopbx-1798731437.280_MNR018_PJSIP/201-00000107';
    [$main, $ami] = $start();
    $id = $main->getBoard()['calls'][0]['id'];
    check('id fits in a REST address', 1, preg_match('~^[^/:]+$~D', rawurldecode(rawurlencode($id))));
    check('id needs no encoding', $id, rawurlencode($id));
    check('listen by that id', ['status' => 'ringing'], $main->monitor($id, 'listen', '100', 'u'));
    check('join by that id', ['status' => 'ringing'], $main->monitor($id, 'join', '100', 'u'));
    $main->transfer($id, 'src', '102', 'u');
    check('transfer by that id', 'BlindTransfer', end($ami->sent)[0]);

    echo "$passed passed, $failed failed\n";
    exit($failed === 0 ? 0 : 1);
}
