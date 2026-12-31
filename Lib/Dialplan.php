<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\Lib;

/**
 * Asterisk contexts of the module.
 */
final class Dialplan
{
    public const string MODE_LISTEN = 'listen';
    public const string MODE_JOIN   = 'join';

    /** Context name => mode. EXTEN in these contexts is the extension of the supervisor. */
    public const array MONITOR_CONTEXTS = [
        'module-call-control-listen' => self::MODE_LISTEN,
        'module-call-control-join'   => self::MODE_JOIN,
    ];

    /** Transfer to an outside number. Inside numbers use the core context [internal-transfer]. */
    public const string OUTSIDE_TRANSFER_CONTEXT = 'module-call-control-transfer';

    /** Channel variable with the Uniqueid of the channel to listen to. */
    public const string TARGET_VARIABLE = 'CALL_CONTROL_TARGET';

    /**
     * ChanSpy options:
     * q - no beep, u - the target is a Uniqueid, E and S - hang up when the call ends,
     * B - barge: both parties hear the supervisor.
     */
    private const array SPY_OPTIONS = [
        self::MODE_LISTEN => 'quES',
        self::MODE_JOIN   => 'quBES',
    ];

    private const string NUMBER_PATTERN = '_[0-9*#+]!';

    public static function monitorContext(string $mode): string
    {
        return (string)array_search($mode, self::MONITOR_CONTEXTS, true);
    }

    public static function generate(): string
    {
        $conf = PHP_EOL;
        foreach (self::MONITOR_CONTEXTS as $context => $mode) {
            $conf .= "[$context]" . PHP_EOL
                . 'exten => ' . self::NUMBER_PATTERN . ',1,NoOp(Call control: ' . $mode . ')' . PHP_EOL
                . "\tsame => n,ChanSpy(\${" . self::TARGET_VARIABLE . '},' . self::SPY_OPTIONS[$mode] . ')' . PHP_EOL
                . "\tsame => n,Hangup()" . PHP_EOL . PHP_EOL;
        }

        // The same steps the core makes for its external numbers, see ExternalPhonesConf and
        // InternalContexts::generatePhoneRedirect(): the route in [outgoing] runs transfer_dial itself.
        return $conf
            . '[' . self::OUTSIDE_TRANSFER_CONTEXT . ']' . PHP_EOL
            . 'exten => ' . self::NUMBER_PATTERN . ',1,Set(__ISTRANSFER=transfer_)' . PHP_EOL
            . "\tsame => n,Set(__QUEUE_SRC_CHAN=\${EMPTY})" . PHP_EOL
            . "\tsame => n,Goto(outgoing,\${EXTEN},1)" . PHP_EOL
            . 'exten => h,1,Goto(transfer_dial_hangup,${EXTEN},1)' . PHP_EOL . PHP_EOL;
    }
}
