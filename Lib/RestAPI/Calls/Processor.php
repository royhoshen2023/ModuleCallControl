<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\Lib\RestAPI\Calls;

use MikoPBX\PBXCoreREST\Lib\PBXApiResult;
use Modules\ModuleCallControl\Lib\CallControlException;
use Modules\ModuleCallControl\Lib\CallControlMain;
use Modules\ModuleCallControl\Lib\Dialplan;
use Phalcon\Di\Injectable;

/**
 * Runs the requests of the Calls resource in the API worker.
 */
class Processor extends Injectable
{
    /**
     * @param array<string, mixed> $request
     */
    public static function callBack(array $request): PBXApiResult
    {
        $action = (string)($request['action'] ?? '');
        $data   = $request['data'] ?? [];
        $id     = (string)($data['id'] ?? '');
        $actor  = self::actor($request['sessionContext'] ?? []);

        $res            = new PBXApiResult();
        $res->processor = __METHOD__;
        $res->function  = $action;

        try {
            $main = new CallControlMain();
            switch ($action) {
                case 'getList':
                    $res->data = $main->getBoard();
                    break;
                case Dialplan::MODE_LISTEN:
                case Dialplan::MODE_JOIN:
                    $res->data = $main->monitor($id, $action, (string)($data['extension'] ?? ''), $actor);
                    break;
                case 'transfer':
                    $main->transfer($id, (string)($data['party'] ?? ''), (string)($data['number'] ?? ''), $actor);
                    break;
                default:
                    throw new CallControlException('module_call_control_ErrorUnknownAction', 400);
            }
            $res->success = true;
        } catch (CallControlException $e) {
            $res->messages['error'][] = $e->getMessage();
            $res->httpCode            = $e->getCode();
        }

        return $res;
    }

    /**
     * @param array<string, mixed> $session
     */
    private static function actor(array $session): string
    {
        $name = (string)($session['user_name'] ?? $session['token_id'] ?? 'localhost');

        return $name . ' from ' . (string)($session['remote_addr'] ?? '127.0.0.1');
    }
}
