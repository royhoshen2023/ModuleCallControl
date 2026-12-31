<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\Lib;

use MikoPBX\Core\Asterisk\Configs\ExtensionsConf;
use MikoPBX\Modules\Config\ConfigClass;

/**
 * Hooks of the module: the dialplan contexts used by listen, join and transfer.
 */
class CallControlConf extends ConfigClass
{
    /**
     * The contexts are reached only by AMI requests of this module. They are not included anywhere,
     * so nobody can dial into them.
     */
    public function extensionGenContexts(): string
    {
        return Dialplan::generate();
    }

    public function onAfterModuleEnable(): void
    {
        ExtensionsConf::reload();
    }

    public function onAfterModuleDisable(): void
    {
        ExtensionsConf::reload();
    }
}
