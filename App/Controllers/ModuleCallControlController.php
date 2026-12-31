<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\App\Controllers;

use MikoPBX\AdminCabinet\Controllers\BaseController;
use MikoPBX\AdminCabinet\Providers\AssetProvider;

class ModuleCallControlController extends BaseController
{
    private const string MODULE_ID = 'ModuleCallControl';

    public function initialize(): void
    {
        if ($this->request->isAjax() === false) {
            $this->view->logoImagePath = $this->url->get() . 'assets/img/cache/' . self::MODULE_ID . '/logo.svg';
        }
        parent::initialize();
    }

    /**
     * The switchboard page. All data comes from the REST API, see module-call-control-index.js.
     */
    public function indexAction(): void
    {
        $this->assets->collection(AssetProvider::HEADER_CSS)
            ->addCss('css/vendor/semantic/modal.min.css', true)
            ->addCss('css/cache/' . self::MODULE_ID . '/module-call-control-index.css', true);

        $this->assets->collection(AssetProvider::FOOTER_JS)
            ->addJs('js/vendor/semantic/modal.min.js', true)
            ->addJs('js/cache/' . self::MODULE_ID . '/module-call-control-index.js', true);
    }
}
