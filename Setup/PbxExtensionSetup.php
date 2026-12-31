<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\Setup;

use MikoPBX\Common\Models\PbxExtensionModules;
use MikoPBX\Common\Models\PbxSettings;
use MikoPBX\Modules\Setup\PbxExtensionSetupBase;

/**
 * Installer. The module keeps no data of its own, only the sidebar icon differs from the defaults.
 */
class PbxExtensionSetup extends PbxExtensionSetupBase
{
    public function addToSidebar(): bool
    {
        $key      = PbxExtensionModules::getMenuSettingsKey($this->moduleUniqueID);
        $settings = PbxSettings::findFirstByKey($key);
        if ($settings === null) {
            $settings      = new PbxSettings();
            $settings->key = $key;
        }
        $settings->value = json_encode([
            'uniqid'        => $this->moduleUniqueID,
            'group'         => 'modules',
            'iconClass'     => 'headphones',
            'caption'       => "Breadcrumb$this->moduleUniqueID",
            'showAtSidebar' => true,
        ]);

        return $settings->save();
    }
}
