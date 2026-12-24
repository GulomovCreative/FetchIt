<?php
/**
 * The dashboard widget: what the protection did on the last days. MODX
 * includes this file and shows what it returns, on MODX 2 and MODX 3.
 *
 * @var modX $modx
 */

if (!class_exists('FetchIt', false)) {
    require_once dirname(dirname(__DIR__)) . '/model/fetchit.class.php';
}

$tallies = FetchIt::service($modx)->guard()->tallies();
if ($tallies === null) {
    return '<p>' . htmlspecialchars($modx->lexicon('fetchit_widget_unavailable')) . '</p>';
}

$labels = [
    'accepted' => 'fetchit_widget_accepted',
    'token' => 'fetchit_widget_token',
    'rate' => 'fetchit_widget_rate',
    'trap' => 'fetchit_widget_trap',
    'pow' => 'fetchit_widget_pow',
    'too_fast' => 'fetchit_widget_too_fast',
    'captcha' => 'fetchit_widget_captcha',
    'captcha_unavailable' => 'fetchit_widget_captcha_unavailable',
    'plugin' => 'fetchit_widget_plugin',
];

$html = '<div class="table-wrapper"><table class="table classy" style="width:100%"><thead><tr><th></th>';
foreach (array_keys($tallies) as $day) {
    $html .= '<th scope="col">' . substr($day, 5) . '</th>';
}
$html .= '<th scope="col">' . htmlspecialchars($modx->lexicon('fetchit_widget_total')) . '</th></tr></thead><tbody>';
foreach ($labels as $name => $label) {
    $numbers = [];
    foreach ($tallies as $counts) {
        $numbers[] = isset($counts[$name]) ? (int)$counts[$name] : 0;
    }
    $numbers[] = array_sum($numbers);
    $html .= '<tr><th scope="row">' . htmlspecialchars($modx->lexicon($label)) . '</th><td>' . implode('</td><td>', $numbers) . '</td></tr>';
}

return $html . '</tbody></table></div>';
