<?php

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\EventManager;

Loc::loadMessages(__FILE__);

class ialex_smtp extends CModule
{
    const partnerName = 'ialex';
    const solutionName = 'smtp';

    public function __construct()
    {
        $arModuleVersion = array();
        include __DIR__ . '/version.php';

        if (is_array($arModuleVersion) && array_key_exists('VERSION', $arModuleVersion)) {
            $this->MODULE_VERSION = $arModuleVersion['VERSION'];
            $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
        }

        $this->MODULE_ID = self::partnerName . '.' . self::solutionName;
        $this->MODULE_NAME = Loc::getMessage('IALEX_SMTP_MODULE_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('IALEX_SMTP_MODULE_DESCRIPTION');
        $this->MODULE_GROUP_RIGHTS = 'N';
        $this->PARTNER_NAME = Loc::getMessage('IALEX_SMTP_MODULE_PARTNER_NAME');
        $this->PARTNER_URI = 'https://ialex.ru';
    }

    public function doInstall()
    {
        ModuleManager::registerModule($this->MODULE_ID);
        $this->installFiles();
        $this->installDb();
        $this->installEvents();
    }

    public function doUninstall()
    {
        $this->unInstallFiles();
        $this->unInstallDb(
            array(
                'savedata' => $_REQUEST['savedata'] ?? null,
                'uninstall' => $_REQUEST['uninstall'] ?? null,
            )
        );
        $this->unInstallEvents();
        ModuleManager::unRegisterModule($this->MODULE_ID);
    }

    public function installDb()
    {
        return true;
    }

    public function unInstallDb($arParams = array())
    {
        return true;
    }

    public function installFiles()
    {
        return true;
    }

    public function unInstallFiles()
    {
        return true;
    }

    public function installEvents()
    {
        EventManager::getInstance()->registerEventHandler(
            'main',
            'OnBeforePhpMail',
            $this->MODULE_ID,
            'IAlex\Smtp',
            'onBeforePhpMail'
        );

        return true;
    }

    public function unInstallEvents()
    {
        EventManager::getInstance()->unRegisterEventHandler(
            'main',
            'OnBeforePhpMail',
            $this->MODULE_ID,
            'IAlex\Smtp',
            'onBeforePhpMail'
        );

        return true;
    }
}
