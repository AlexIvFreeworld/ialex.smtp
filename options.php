<?php

use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Localization\Loc;

if (!$USER->IsAdmin()) {
    return;
}

if (!\Bitrix\Main\Loader::includeModule('ialex.smtp')) {
    return;
}

IncludeModuleLangFile($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/options.php');
Loc::loadMessages(__FILE__);

include_once __DIR__ . '/default_option.php';

$defaultOptions = isset($ialex_smtp_default_option) && is_array($ialex_smtp_default_option)
    ? $ialex_smtp_default_option
    : array();

$secureOptions = array(
    'none' => Loc::getMessage('IALEX_SMTP_SECURE_NONE'),
    'tls' => Loc::getMessage('IALEX_SMTP_SECURE_TLS'),
    'ssl' => Loc::getMessage('IALEX_SMTP_SECURE_SSL'),
);

$arDefaultValues['default'] = $defaultOptions;

$arAllOptions = array(
    array('enabled', Loc::getMessage('IALEX_SMTP_ENABLED'), $defaultOptions['enabled'], array('checkbox')),
    array('host', Loc::getMessage('IALEX_SMTP_HOST'), $defaultOptions['host'], array('text', 40)),
    array('port', Loc::getMessage('IALEX_SMTP_PORT'), $defaultOptions['port'], array('text', 10)),
    array('secure', Loc::getMessage('IALEX_SMTP_SECURE'), $defaultOptions['secure'], array('selectbox', $secureOptions)),
    array('auth', Loc::getMessage('IALEX_SMTP_AUTH'), $defaultOptions['auth'], array('checkbox')),
    array('username', Loc::getMessage('IALEX_SMTP_USERNAME'), $defaultOptions['username'], array('text', 40)),
    array('password', Loc::getMessage('IALEX_SMTP_PASSWORD'), $defaultOptions['password'], array('password', 40)),
    array('from_email', Loc::getMessage('IALEX_SMTP_FROM_EMAIL'), $defaultOptions['from_email'], array('text', 40)),
    array('from_name', Loc::getMessage('IALEX_SMTP_FROM_NAME'), $defaultOptions['from_name'], array('text', 40)),
    array('reply_to_email', Loc::getMessage('IALEX_SMTP_REPLY_TO_EMAIL'), $defaultOptions['reply_to_email'], array('text', 40)),
    array('reply_to_name', Loc::getMessage('IALEX_SMTP_REPLY_TO_NAME'), $defaultOptions['reply_to_name'], array('text', 40)),
    array('timeout', Loc::getMessage('IALEX_SMTP_TIMEOUT'), $defaultOptions['timeout'], array('text', 10)),
    array('charset', Loc::getMessage('IALEX_SMTP_CHARSET'), $defaultOptions['charset'], array('text', 20)),
    array('debug', Loc::getMessage('IALEX_SMTP_DEBUG'), $defaultOptions['debug'], array('checkbox')),
);

$aTabs = array(
    array(
        'DIV' => 'edit1',
        'TAB' => GetMessage('MAIN_TAB_SET'),
        'ICON' => 'ib_settings',
        'TITLE' => GetMessage('MAIN_TAB_TITLE_SET'),
    ),
);

$tabControl = new CAdminTabControl('tabControl', $aTabs);

$request = Context::getCurrent()->getRequest();
$currentAction = null;
$backUrl = (string) $request->get('back_url_settings');

if ($request->getPost('Update') !== null) {
    $currentAction = 'save';
} elseif ($request->getPost('Apply') !== null) {
    $currentAction = 'apply';
} elseif ($request->getPost('RestoreDefaults') !== null) {
    $currentAction = 'reset';
}

if ($request->isPost() && $currentAction !== null && check_bitrix_sessid()) {
    if ($currentAction === 'reset') {
        foreach ($arDefaultValues['default'] as $key => $value) {
            Option::delete('ialex.smtp', array('name' => $key));
        }
    } else {
        foreach ($arAllOptions as $arOption) {
            $name = $arOption[0];
            $type = $arOption[3][0];
            $val = $request->getPost($name);

            if ($val === null) {
                $val = '';
            }

            if ($type === 'checkbox' && $val !== 'Y') {
                $val = 'N';
            }

            if (is_string($val)) {
                $val = trim($val);
            }

            Option::set('ialex.smtp', $name, (string) $val);
        }
    }

    if ($currentAction === 'save' && $backUrl !== '') {
        LocalRedirect($backUrl);
    } else {
        LocalRedirect(
            $APPLICATION->GetCurPage() .
            '?mid=' . urlencode($mid) .
            '&lang=' . urlencode(LANGUAGE_ID) .
            '&back_url_settings=' . urlencode($backUrl) .
            '&' . $tabControl->ActiveTabParam()
        );
    }
}

$tabControl->Begin();
?>
<form method="post" action="<?php echo $APPLICATION->GetCurPage(); ?>?mid=<?php echo urlencode($mid); ?>&amp;lang=<?php echo LANGUAGE_ID; ?>">
    <?php $tabControl->BeginNextTab(); ?>
    <?php foreach ($arAllOptions as $arOption): ?>
        <?php
        $val = Option::get('ialex.smtp', $arOption[0], $arOption[2]);
        $type = $arOption[3];
        ?>
        <tr>
            <td width="40%" nowrap>
                <label for="<?php echo htmlspecialcharsbx($arOption[0]); ?>"><?php echo $arOption[1]; ?>:</label>
            </td>
            <td width="60%">
                <?php if ($type[0] === 'checkbox'): ?>
                    <input
                        type="checkbox"
                        id="<?php echo htmlspecialcharsbx($arOption[0]); ?>"
                        name="<?php echo htmlspecialcharsbx($arOption[0]); ?>"
                        value="Y"
                        <?php if ($val === 'Y') { echo 'checked'; } ?>
                    >
                <?php elseif ($type[0] === 'text' || $type[0] === 'password'): ?>
                    <input
                        type="<?php echo $type[0] === 'password' ? 'password' : 'text'; ?>"
                        size="<?php echo (int) $type[1]; ?>"
                        maxlength="255"
                        value="<?php echo htmlspecialcharsbx($val); ?>"
                        name="<?php echo htmlspecialcharsbx($arOption[0]); ?>"
                        autocomplete="<?php echo $type[0] === 'password' ? 'new-password' : 'off'; ?>"
                    >
                <?php elseif ($type[0] === 'selectbox'): ?>
                    <select name="<?php echo htmlspecialcharsbx($arOption[0]); ?>">
                        <?php foreach ($type[1] as $key => $value): ?>
                            <option value="<?php echo htmlspecialcharsbx($key); ?>" <?php if ((string) $key === (string) $val) { echo 'selected'; } ?>>
                                <?php echo htmlspecialcharsbx($value); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>

    <?php $tabControl->Buttons(); ?>
    <input type="submit" name="Update" value="<?php echo GetMessage('MAIN_SAVE'); ?>" title="<?php echo GetMessage('MAIN_OPT_SAVE_TITLE'); ?>" class="adm-btn-save">
    <input type="submit" name="Apply" value="<?php echo GetMessage('MAIN_OPT_APPLY'); ?>" title="<?php echo GetMessage('MAIN_OPT_APPLY_TITLE'); ?>">
    <?php if ($backUrl !== ''): ?>
        <input type="button" name="Cancel" value="<?php echo GetMessage('MAIN_OPT_CANCEL'); ?>" title="<?php echo GetMessage('MAIN_OPT_CANCEL_TITLE'); ?>" onclick="window.location='<?php echo htmlspecialcharsbx(CUtil::addslashes($backUrl)); ?>'">
        <input type="hidden" name="back_url_settings" value="<?php echo htmlspecialcharsbx($backUrl); ?>">
    <?php endif; ?>
    <input type="submit" name="RestoreDefaults" title="<?php echo GetMessage('MAIN_HINT_RESTORE_DEFAULTS'); ?>" onclick="return confirm('<?php echo AddSlashes(GetMessage('MAIN_HINT_RESTORE_DEFAULTS_WARNING')); ?>')" value="<?php echo GetMessage('MAIN_RESTORE_DEFAULTS'); ?>">
    <?php echo bitrix_sessid_post(); ?>
    <?php $tabControl->End(); ?>
</form>
