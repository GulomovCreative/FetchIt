<?php
include_once 'setting.inc.php';

$_lang['fetchit'] = 'FetchIt';

$_lang['fetchit_submit'] = 'Отправить';
$_lang['fetchit_reset'] = 'Очистить';

$_lang['fetchit_label_name'] = 'Имя';
$_lang['fetchit_label_email'] = 'E-mail';
$_lang['fetchit_label_message'] = 'Сообщение';

$_lang['fetchit_err_action_ns'] = 'Не указан ключ формы (action).';
$_lang['fetchit_err_action_nf'] = 'Не могу найти указанный ключ формы (action).';
$_lang['fetchit_err_chunk_ns'] = 'Не указан чанк для обработки формы.';
$_lang['fetchit_err_chunk_nf'] = 'Не могу найти указанный чанк "[[+name]]" с формой.';
$_lang['fetchit_err_snippet_ns'] = 'Не указан сниппет для обработки формы.';
$_lang['fetchit_err_snippet_nf'] = 'Не могу найти указанный сниппет "[[+name]]" для обработки формы.';
$_lang['fetchit_err_request'] = 'Не удалось отправить форму. Попробуйте ещё раз.';
$_lang['fetchit_err_timeout'] = 'Сервер не ответил вовремя. Возможно, форма уже отправлена — попробуйте ещё раз, если не получите подтверждения.';
$_lang['fetchit_err_too_large'] = 'Отправленные данные слишком большие. Приложите файлы меньшего размера и попробуйте ещё раз.';
$_lang['fetchit_err_token'] = 'Форма устарела. Отправьте её ещё раз.';
$_lang['fetchit_err_too_fast'] = 'Форма отправлена слишком быстро. Отправьте её ещё раз.';
$_lang['fetchit_err_rate'] = 'Слишком много отправок. Попробуйте позже.';
$_lang['fetchit_err_store'] = 'Сейчас форму не удаётся проверить. Попробуйте позже.';
$_lang['fetchit_err_pending'] = 'Форма ещё обрабатывается. Подождите немного.';
$_lang['fetchit_err_pow'] = 'Не удалось подтвердить отправку. Обновите страницу и отправьте форму ещё раз.';
$_lang['fetchit_err_captcha'] = 'Проверка на спам не пройдена. Обновите страницу и отправьте форму ещё раз.';
$_lang['fetchit_err_captcha_client'] = 'Не удалось пройти проверку на спам. Убедитесь, что её ничто не блокирует на странице, и попробуйте ещё раз.';
$_lang['fetchit_err_captcha_unavailable'] = 'Проверка на спам сейчас недоступна. Попробуйте ещё раз через несколько минут.';
$_lang['fetchit_notifier_close'] = 'Закрыть';
$_lang['fetchit_trap_label'] = 'Оставьте это поле пустым';
$_lang['fetchit_err_has_errors'] = 'Форма содержит ошибки';
$_lang['fetchit_success_submit'] = 'Форма успешно отправлена';

$_lang['fetchit_widget'] = 'FetchIt: защита от спама';
$_lang['fetchit_widget_desc'] = 'Сколько отправок форм защита пропустила и отклонила за последние 7 дней, по причинам.';
$_lang['fetchit_widget_total'] = 'Всего отправок';
$_lang['fetchit_widget_accepted'] = 'Пропущено';
$_lang['fetchit_widget_refused'] = 'Отклонено';
$_lang['fetchit_widget_refused_share'] = 'Доля отклонённых';
$_lang['fetchit_widget_percent'] = '[[+number]] %';
$_lang['fetchit_widget_of_all'] = '[[+share]] отправок';
$_lang['fetchit_widget_of_refused'] = '[[+share]] отказов';
$_lang['fetchit_widget_reasons'] = 'Почему отклонено';
$_lang['fetchit_widget_none_refused'] = 'За эти дни защита не отклонила ни одной отправки.';
$_lang['fetchit_widget_token'] = 'Токен не принят';
$_lang['fetchit_widget_token_hint'] = 'Устарел, использован, неверный или его нет';
$_lang['fetchit_widget_rate'] = 'Лимит отправок';
$_lang['fetchit_widget_trap'] = 'Поле-ловушка';
$_lang['fetchit_widget_pow'] = 'Proof-of-work';
$_lang['fetchit_widget_too_fast'] = 'Отправлено слишком быстро';
$_lang['fetchit_widget_captcha'] = 'Капча не пройдена';
$_lang['fetchit_widget_captcha_unavailable'] = 'Капча недоступна';
$_lang['fetchit_widget_plugin'] = 'Отклонено плагином';
$_lang['fetchit_widget_days'] = 'По дням';
$_lang['fetchit_widget_day'] = '[[+date]]: пропущено [[+accepted]], отклонено [[+refused]]';
// The format of PHP date() for the days of the widget.
$_lang['fetchit_widget_date'] = 'd.m';
$_lang['fetchit_widget_period'] = 'За 7 дней: [[+from]] – [[+to]]';
$_lang['fetchit_widget_settings'] = 'Настройки защиты';
$_lang['fetchit_widget_empty'] = 'За последние 7 дней отправок не было';
$_lang['fetchit_widget_empty_hint'] = 'Защита включена. Как только посетитель отправит форму, здесь появятся цифры.';
$_lang['fetchit_widget_off'] = 'Защита выключена';
$_lang['fetchit_widget_off_hint'] = 'Проверки на спам не выполняются, новые отправки не считаются. Включить защиту можно настройкой fetchit.protection.';
$_lang['fetchit_widget_unavailable'] = 'Не удалось прочитать счётчики, причина в журнале ошибок.';
