<?php

use Nails\Admin\Helper;

if (!empty($oItem)) {
    ?>
    <div class="js-admin-session--also-here" data-prefix="Another user is currently editing this item:"></div>
    <?php
}
?>
<div class="group-defaultcontroller edit" <?=$CONFIG['EDIT_PAGE_ID'] ? 'id="' . $CONFIG['EDIT_PAGE_ID'] . '"' : ''?>>
    <?php

    echo $CONFIG['EDIT_HTML_HEADER'];
    echo form_open(
        '',
        !empty($CONFIG['FLOATING_CONFIG']['unsaved_changes']) ? 'data-unsaved-changes' : ''
    );
    echo Helper::tabsFromGroupedFields(
        $aTabs,
        $oItem ?? null,
        $CONFIG['FIELDSET_COLLAPSE'] ?? []
    );
    echo Helper::floatingControls($CONFIG['FLOATING_CONFIG']);
    echo form_close();
    echo $CONFIG['EDIT_HTML_HEADER'];

    ?>
</div>
