<?php
include_once 'setting.inc.php';

$_lang['fetchit'] = 'FetchIt';

$_lang['fetchit_submit'] = 'Submit';
$_lang['fetchit_reset'] = 'Reset';

$_lang['fetchit_label_name'] = 'Name';
$_lang['fetchit_label_email'] = 'Email';
$_lang['fetchit_label_message'] = 'Message';

$_lang['fetchit_err_action_ns'] = 'Form key is not specified (action).';
$_lang['fetchit_err_action_nf'] = 'Form key not found (action).';
$_lang['fetchit_err_chunk_ns'] = 'Chunk not found.';
$_lang['fetchit_err_chunk_nf'] = 'Chunk not found with name "[[+name]]".';
$_lang['fetchit_err_snippet_ns'] = 'Snippet not specified.';
$_lang['fetchit_err_snippet_nf'] = 'Snippet not found with name "[[+name]]".';
$_lang['fetchit_err_request'] = 'Could not send the form. Please try again.';
$_lang['fetchit_err_timeout'] = 'The server did not answer in time. The form may have been sent: try again if you get no confirmation.';
$_lang['fetchit_err_too_large'] = 'The data sent is too large. Attach smaller files and try again.';
$_lang['fetchit_err_token'] = 'The form has expired. Please send it again.';
$_lang['fetchit_err_too_fast'] = 'The form was sent too fast. Please send it again.';
$_lang['fetchit_err_rate'] = 'Too many submissions. Please try again later.';
$_lang['fetchit_err_store'] = 'The form cannot be checked right now. Please try again later.';
$_lang['fetchit_err_pending'] = 'The form is still being processed. Please wait a moment.';
$_lang['fetchit_err_pow'] = 'The form could not be confirmed. Please reload the page and send it again.';
$_lang['fetchit_err_captcha'] = 'The spam check was not passed. Please reload the page and send the form again.';
$_lang['fetchit_err_captcha_client'] = 'The spam check could not be completed. Make sure nothing on the page blocks it and try again.';
$_lang['fetchit_err_captcha_unavailable'] = 'The spam check is unavailable right now. Please try again in a few minutes.';
$_lang['fetchit_notifier_close'] = 'Close';
$_lang['fetchit_trap_label'] = 'Leave this field empty';
$_lang['fetchit_err_has_errors'] = 'The form has errors';
$_lang['fetchit_success_submit'] = 'The form has been successfully submitted';

$_lang['fetchit_widget'] = 'FetchIt: spam protection';
$_lang['fetchit_widget_desc'] = 'Submissions of forms the protection let through and refused over the last 7 days, by reason.';
$_lang['fetchit_widget_accepted'] = 'Let through';
$_lang['fetchit_widget_token'] = 'Token (expired, used, invalid or missing)';
$_lang['fetchit_widget_rate'] = 'Limit of submissions';
$_lang['fetchit_widget_trap'] = 'Trap field';
$_lang['fetchit_widget_pow'] = 'Proof of work';
$_lang['fetchit_widget_too_fast'] = 'Sent too fast';
$_lang['fetchit_widget_captcha'] = 'Captcha not passed';
$_lang['fetchit_widget_captcha_unavailable'] = 'Captcha unavailable';
$_lang['fetchit_widget_plugin'] = 'Refused by a plugin';
$_lang['fetchit_widget_total'] = 'Total';
$_lang['fetchit_widget_unavailable'] = 'The counters cannot be read, see the error log.';
