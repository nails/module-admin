<?php

use Nails\Admin\Helper;
use Nails\Common\Factory;
use Nails\Common\Interfaces;

/**
 * @var string                        $sFormUrl
 * @var Factory\Component             $oComponent
 * @var Interfaces\Component\Settings $oSetting
 * @var array                         $aTabs
 */

echo form_open($sFormUrl);
echo Helper::tabsFromGroupedFields($aTabs);
echo Helper::floatingControls();
echo form_close();
