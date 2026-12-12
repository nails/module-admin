<?php

namespace Nails\Admin\Admin\Controller;

use Nails\Admin\Constants;
use Nails\Admin\Controller\Base;
use Nails\Admin\Factory\Nav;
use Nails\Common\Exception\FactoryException;
use Nails\Common\Exception\NailsException;
use Nails\Common\Exception\ValidationException;
use Nails\Common\Factory\Component;
use Nails\Common\Interfaces;
use Nails\Common\Service\FormValidation;
use Nails\Common\Service\Input;
use Nails\Components;
use Nails\Factory;
use stdClass;

/**
 * Class Settings
 *
 * @package Nails\Admin\Admin
 */
class Settings extends Base
{
    /**
     * @var stdClass[]
     */
    protected static array $aSettings = [];

    // --------------------------------------------------------------------------

    /**
     * @throws FactoryException
     * @throws NailsException
     */
    public static function announce(): Nav|array|null
    {
        /** @var Nav $oNav */
        $oNav = Factory::factory('Nav', Constants::MODULE_SLUG);
        $oNav
            ->setLabel('Settings')
            ->setIcon('fa-wrench');

        static::discoverSettings();

        foreach (static::$aSettings as $sSlug => $oSetting) {

            if (!static::canAccess($oSetting)) {
                continue;
            }

            $oNav->addAction(
                $oSetting->label,
                'index?setting=' . $sSlug,
                array_filter([

                    $oSetting->component->type === 'driver'
                        ? Factory::factory('NavAlert', Constants::MODULE_SLUG)
                        ->setValue('Driver')
                        ->setLabel($oSetting->component->forModule)
                        ->setSeverity('warning')
                        : null,

                    $oSetting->component->type === 'skin'
                        ? Factory::factory('NavAlert', Constants::MODULE_SLUG)
                        ->setValue('Skin')
                        ->setLabel($oSetting->component->forModule)
                        ->setSeverity('info')
                        : null,
                ])
            );
        }

        return $oNav;
    }

    // --------------------------------------------------------------------------

    /**
     * Discovers component settings classes
     *
     * @throws NailsException
     */
    protected static function discoverSettings(): void
    {
        if (empty(static::$aSettings)) {
            foreach (Components::available() as $oComponent) {

                $aClasses = $oComponent
                    ->findClasses('Settings')
                    ->whichImplement(Interfaces\Component\Settings::class);

                foreach ($aClasses as $sClass) {

                    /** @var Interfaces\Component\Settings $oClass */
                    $oClass = new $sClass();
                    // Remove the leading backslash as calls to `::class` don't have leading slashes
                    $sSlug = md5(preg_replace('/^\\\\/', '', $sClass));

                    static::$aSettings[$sSlug] = (object) [
                        'label'     => $oClass->getLabel(),
                        'slug'      => $sSlug,
                        'instance'  => $oClass,
                        'component' => $oComponent,
                    ];
                }
            }

            arraySortMulti(static::$aSettings, 'label');
        }
    }

    // --------------------------------------------------------------------------

    /**
     * Renders the settings page
     *
     * @throws FactoryException
     * @throws NailsException
     */
    public function index()
    {
        /** @var Input $oInput */
        $oInput = Factory::service('Input');
        /** @var FormValidation $oFormValidation */
        $oFormValidation = Factory::service('FormValidation');

        static::discoverSettings();

        $oSetting = static::$aSettings[$oInput->get('setting')] ?? null;
        if (empty($oSetting)) {
            show404();
        }

        if (!static::canAccess($oSetting)) {
            unauthorised();
        }

        if ($oInput->post()) {
            try {

                $oFormValidation
                    ->buildValidator(array_combine(
                        array_map(function (Components\Setting $oField) {
                            return $oField->getKey();
                        }, $oSetting->instance->get()),
                        array_map(function (Components\Setting $oField) {
                            return $oField->getValidation();
                        }, $oSetting->instance->get())
                    ))
                    ->run();

                /** @var Components\Setting $oField */
                foreach ($oSetting->instance->get() as $oField) {
                    if (!$oField->isReadOnly()) {

                        $sKey       = $this->normaliseKey($oField->getKey());
                        $mValue     = $oInput->post($sKey);
                        $cFormatter = $oField->getSaveFormatter();

                        if ($cFormatter !== null) {
                            $mValue = call_user_func($cFormatter, $mValue);
                        }

                        setAppSetting(
                            $sKey,
                            $oSetting->component->slug,
                            $mValue,
                            $oField->isEncrypted()
                        );
                    }
                }

                $this->oUserFeedback->success(sprintf(
                    '%s settings saved',
                    $oSetting->label
                ));

                redirect($this->compileFormUrl($oSetting));

            } catch (ValidationException $e) {
                $this->oUserFeedback->error($e->getMessage());
            }
        }

        $this
            ->setData('sFormUrl', $this->compileFormUrl($oSetting))
            ->setData('oComponent', $oSetting->component)
            ->setData('oSetting', $oSetting->instance)
            ->setData('aTabs', $this->compileTabs(
                $this->getSettingsWithDefaults(
                    $oSetting->instance,
                    $oSetting->component
                )
            ))
            ->setTitles(['Manage Settings', $oSetting->label])
            ->loadView('index');
    }

    // --------------------------------------------------------------------------

    /**
     * Whether the current user may open and save this settings page
     */
    protected static function canAccess(stdClass $oSetting): bool
    {
        /** @var \Nails\Admin\Service\Permission $oPermission */
        $oPermission = Factory::service('Permission', Constants::MODULE_SLUG);

        return $oPermission->userCanAccessSettings($oSetting->instance->getPermission());
    }

    // --------------------------------------------------------------------------

    /**
     * Compiles the form URL
     *
     * @param stdClass $oSetting The setting object
     */
    protected function compileFormUrl(stdClass $oSetting): string
    {
        return siteUrl(uri_String() . '?setting=' . $oSetting->slug);
    }

    // --------------------------------------------------------------------------

    /**
     * Compiles the settings into tabs, then fieldsets within each tab
     *
     * @param Components\Setting[] $settings The setting objects
     *
     * @return array<string, array<string, Components\Setting[]>>
     */
    protected function compileTabs(array $settings): array
    {
        $tabs = [];

        foreach ($settings as $setting) {

            $tab      = $setting->getTab();
            $fieldset = $setting->getFieldset();

            if (!array_key_exists($tab, $tabs)) {
                $tabs[$tab] = [];
            }

            if (!array_key_exists($fieldset, $tabs[$tab])) {
                $tabs[$tab][$fieldset] = [];
            }

            $tabs[$tab][$fieldset][] = $setting;
        }

        return $tabs;
    }

    // --------------------------------------------------------------------------

    /**
     * @param Interfaces\Component\Settings $oSettings  The setting object
     * @param Component                     $oComponent The component object
     *
     * @throws FactoryException
     */
    protected function getSettingsWithDefaults(Interfaces\Component\Settings $oSettings, Component $oComponent): array
    {
        $aSettings = $oSettings->get();
        foreach ($aSettings as $oSetting) {

            $mValue = appSetting(
                $this->normaliseKey($oSetting->getKey()),
                $oComponent->slug
            );

            $cFormatter = $oSetting->getRenderFormatter();
            if ($cFormatter !== null) {
                $mValue = call_user_func($cFormatter, $mValue);
            }

            if (!is_null($mValue)) {
                $oSetting->setDefault($mValue);
            }
        }

        return $aSettings;
    }

    // --------------------------------------------------------------------------

    /**
     * Trailing square brackets are a quirk of the form validation system and should be removed for lookup
     *
     * @param string $sKey The key to normalise
     */
    protected function normaliseKey(string $sKey): string
    {
        return preg_replace('/\[]$/', '', $sKey);
    }
}
