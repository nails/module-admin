<?php

namespace Tests\Admin\Stub;

use Nails\Admin\Controller\DefaultController;
use Nails\Common\Service\UserFeedback;

class DeleteController extends DefaultController
{
    const CONFIG_MODEL_NAME = 'Item';

    public function __construct(UserFeedback $oFeedback)
    {
        $this->oUserFeedback = $oFeedback;
        $this->aConfig       = [
            'BASE_URL'     => 'https://example.test/items',
            'DELETE_DATA'  => [],
            'DESTROY_DATA' => [],
        ];
    }
}
