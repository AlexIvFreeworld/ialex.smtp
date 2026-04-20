<?php

CModule::AddAutoloadClasses(
    'ialex.smtp',
    array(
        'IAlex\Smtp' => 'classes/general/IAlexSmtp.php',
        'IAlex\PreparedMailer' => 'classes/general/IAlexPreparedMailer.php',
    )
);

if (!function_exists('custom_mail')) {
    function custom_mail(
        $to,
        $subject,
        $message,
        $additional_headers = '',
        $additional_parameters = '',
        \Bitrix\Main\Mail\Context $context = null
    ) {
        return \IAlex\Smtp::sendCustomMail(
            $to,
            $subject,
            $message,
            $additional_headers,
            $additional_parameters,
            $context
        );
    }
}
