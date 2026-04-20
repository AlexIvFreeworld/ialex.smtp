# ialex.smtp

Bitrix-модуль для отправки почты через SMTP на базе PHPMailer.

## Что делает модуль

- Хранит SMTP-настройки в стандартных опциях Bitrix.
- Подключает PHPMailer без Composer, вручную, внутри модуля.
- Дает PHP-обертку `\IAlex\Smtp` для отправки писем из проекта.
- Позволяет проверить подключение к SMTP через `\IAlex\Smtp::testConnection()`.
- Перехватывает штатную отправку Bitrix на уровне `bxmail()` через `custom_mail()`.

## Как встроен в Bitrix

- При установленном модуле регистрируется обработчик `main:OnBeforePhpMail`.
- На первом вызове `bxmail()` Bitrix подгружает модуль.
- Модуль объявляет глобальную функцию `custom_mail()`.
- Дальше `bxmail()` вместо стандартного `mail()` отправляет письмо через SMTP-настройки модуля.

Шаблоны `CEvent::Send()` и очереди Bitrix продолжают работать штатно, меняется только транспорт отправки.

## Библиотека

В модуль включен официальный PHPMailer `v7.0.2`.

- Исходный проект: `https://github.com/PHPMailer/PHPMailer`
- Лицензия библиотеки лежит в `lib/PHPMailer/LICENSE`

## Основные файлы

- `install/index.php` - установка и удаление модуля
- `install/version.php` - версия модуля
- `include.php` - автозагрузка классов модуля и PHPMailer
- `classes/general/IAlexSmtp.php` - обертка над PHPMailer
- `options.php` - настройки модуля в админке
- `default_option.php` - значения по умолчанию
- `lib/PHPMailer/*` - встроенные файлы PHPMailer

## Настройки модуля

- Включить модуль
- SMTP-хост
- Порт
- Тип шифрования
- Использовать SMTP-аутентификацию
- Логин
- Пароль
- Email отправителя
- Имя отправителя
- Email для Reply-To
- Имя для Reply-To
- Таймаут
- Кодировка
- Логирование SMTP-диалога в журнал Bitrix

Ошибки отправки модуль пишет в журнал событий Bitrix всегда.
При включенной опции логирования дополнительно пишется низкоуровневый SMTP-диалог через `AddMessage2Log`.

## Пример использования

```php
<?php

\Bitrix\Main\Loader::includeModule('ialex.smtp');

\IAlex\Smtp::send(array(
    'to' => array(
        array(
            'email' => 'user@example.com',
            'name' => 'Тестовый получатель',
        ),
    ),
    'subject' => 'Проверка SMTP',
    'body' => '<b>Письмо отправлено через ialex.smtp</b>',
    'alt_body' => 'Письмо отправлено через ialex.smtp',
    'is_html' => true,
));
```

## Пример проверки подключения

```php
<?php

\Bitrix\Main\Loader::includeModule('ialex.smtp');

\IAlex\Smtp::testConnection();
```

## Формат данных для `send()`

- `to`: строка, массив строк или массив адресов вида `array('email' => 'a@b.c', 'name' => 'Name')`
- `subject`: тема письма
- `body`: тело письма
- `alt_body`: текстовая альтернатива для HTML-письма
- `is_html`: `true` или `false`
- `cc`: необязательно
- `bcc`: необязательно
- `reply_to`: необязательно
- `attachments`: массив путей или массивов вида `array('path' => '/abs/file.pdf', 'name' => 'file.pdf')`
- `headers`: массив дополнительных заголовков

## Заметки для разработки

- После изменения структуры настроек стоит повышать версию в `install/version.php`.
- После изменения `install/index.php` модуль нужно переустановить или обновить через Bitrix, чтобы регистрация событий применилась.
