<?php
/**
 * The dashboard widget: what the protection did on the last days. MODX
 * includes this file and shows what it returns, on MODX 2 and MODX 3.
 *
 * All the numbers are in the markup; assets/components/fetchit/widget/ holds
 * the styles, the colours of the reasons among them, and the script that
 * highlights a reason in the ring and in the list together.
 *
 * @var modX $modx
 */

if (!class_exists('FetchIt', false)) {
    require_once dirname(dirname(__DIR__)) . '/model/fetchit.class.php';
}

$service = FetchIt::service($modx);

$escape = function ($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};
$text = function ($key, array $params = []) use ($modx, $escape) {
    return $escape($modx->lexicon($key, $params));
};
$asset = function ($file) use ($service, $escape) {
    $time = @filemtime($service->config['assetsPath'] . 'widget/' . $file);

    return $escape($service->config['assetsUrl'] . 'widget/' . $file . ($time ? '?v=' . $time : ''));
};
// For CSS and SVG: PHP 7 writes a float with the comma of the locale.
$decimal = function ($number) {
    return number_format($number, 2, '.', '');
};
$number = function ($number) {
    return number_format($number, 0, '', "\u{a0}");
};
// Not escaped. A share that is not zero or whole never reads as "0%" or "100%".
$percent = function ($part, $whole) use ($modx) {
    $share = $whole > 0 ? $part / $whole * 100 : 0;
    if ($share > 0 && $share < 1) {
        $share = '<1';
    } elseif ($share > 99 && $share < 100) {
        $share = '>99';
    } else {
        $share = (string)round($share);
    }

    return $modx->lexicon('fetchit_widget_percent', ['number' => $share]);
};
$wrap = function ($html) use ($asset) {
    return '<link rel="stylesheet" href="' . $asset('widget.css') . '"><div class="fetchit-widget">' . $html . '</div>'
        . '<script src="' . $asset('widget.js') . '" defer></script>';
};

$tallies = $service->guard()->tallies();
if ($tallies === null) {
    return $wrap('<p>' . $text('fetchit_widget_unavailable') . '</p>');
}

// In the order of the ring and the list; widget.css gives each its colour.
$reasons = [
    'token' => 'fetchit_widget_token',
    'rate' => 'fetchit_widget_rate',
    'trap' => 'fetchit_widget_trap',
    'pow' => 'fetchit_widget_pow',
    'too_fast' => 'fetchit_widget_too_fast',
    'captcha' => 'fetchit_widget_captcha',
    'captcha_unavailable' => 'fetchit_widget_captcha_unavailable',
    'plugin' => 'fetchit_widget_plugin',
];
$hints = ['token' => 'fetchit_widget_token_hint'];

$totals = array_fill_keys(array_merge(['accepted'], array_keys($reasons)), 0);
$days = [];
foreach (array_reverse($tallies, true) as $day => $counts) {
    $counts = array_intersect_key($counts, $totals);
    foreach ($counts as $name => $count) {
        $totals[$name] += $count;
    }
    $accepted = isset($counts['accepted']) ? $counts['accepted'] : 0;
    $days[] = [
        'date' => date($modx->lexicon('fetchit_widget_date'), strtotime($day)),
        'accepted' => $accepted,
        'refused' => array_sum($counts) - $accepted,
    ];
}
$total = array_sum($totals);
$refused = $total - $totals['accepted'];
$enabled = $service->guard()->enabled();

$footer = '<div class="fetchit-widget__footer"><p>' . $text('fetchit_widget_period', [
    'from' => $days[0]['date'],
    'to' => $days[count($days) - 1]['date'],
]) . '</p>';
if ($modx->hasPermission('settings')) {
    $footer .= '<a href="' . $escape($modx->getOption('manager_url')) . '?a=system/settings&amp;ns=fetchit">'
        . $text('fetchit_widget_settings') . ' <span aria-hidden="true">→</span></a>';
}
$footer .= '</div>';

$state = $enabled ? 'empty' : 'off';
$message = '<p class="fetchit-widget__title">' . $text($enabled ? 'fetchit_widget_empty' : 'fetchit_widget_off') . '</p>'
    . '<p>' . $text($enabled ? 'fetchit_widget_empty_hint' : 'fetchit_widget_off_hint') . '</p>';

if ($total === 0) {
    return $wrap('<div class="fetchit-widget__top fetchit-widget__top--' . $state . '">'
        . '<svg class="fetchit-widget__ring" viewBox="0 0 156 156" aria-hidden="true"><circle cx="78" cy="78" r="67"/>'
        . '<path d="M78 58l17 6v13c0 10-7 17-17 21c-10-4-17-11-17-21V64z' . ($enabled ? '' : 'M62 98l32-40') . '"/></svg>'
        . '<div class="fetchit-widget__message">' . $message . '</div></div>' . $footer);
}

// What an item shows in the middle of the ring while it is highlighted.
$item = function ($key, $label, $count, $share) {
    return ' data-key="' . $key . '" data-name="' . $label . '" data-count="' . $count . '" data-share="' . $share . '" tabindex="0"';
};

// The ring: every arc is a dash of a circle, at least 5 units long, 2 of them the gap.
$length = 2 * M_PI * 67;
$arcs = [];
foreach (array_filter($totals) as $name => $count) {
    $arcs[$name] = max($count / $total * $length, 5);
}
$scale = $length / array_sum($arcs);
$start = 0;
$ring = '';
foreach ($arcs as $name => $arc) {
    $arc *= $scale;
    $ring .= '<circle cx="78" cy="78" r="67" data-key="' . $name . '" stroke-dasharray="'
        . $decimal(count($arcs) > 1 ? $arc - 2 : $arc) . ' ' . $decimal($length) . '" stroke-dashoffset="' . $decimal(-$start) . '"/>';
    $start += $arc;
}

$summary = $text('fetchit_widget_total') . ': ' . $number($total) . '. '
    . $text('fetchit_widget_accepted') . ': ' . $number($totals['accepted']) . ' (' . $escape($percent($totals['accepted'], $total)) . '). '
    . $text('fetchit_widget_refused') . ': ' . $number($refused) . ' (' . $escape($percent($refused, $total)) . ').';

$html = $enabled ? '' : '<div class="fetchit-widget__notice">' . $message . '</div>';
$html .= '<div class="fetchit-widget__top"><div class="fetchit-widget__chart">'
    . '<svg class="fetchit-widget__ring" viewBox="0 0 156 156" role="img" aria-label="' . $summary . '">' . $ring . '</svg>'
    . '<div class="fetchit-widget__center" aria-hidden="true"><span>' . $text('fetchit_widget_total') . '</span><b>' . $number($total) . '</b></div>'
    . '<div class="fetchit-widget__center" aria-hidden="true" hidden><span></span><b></b><span></span></div></div>'
    . '<dl class="fetchit-widget__cards">'
    . '<div' . $item('accepted', $text('fetchit_widget_accepted'), $number($totals['accepted']),
        $text('fetchit_widget_of_all', ['share' => $percent($totals['accepted'], $total)])) . '>'
    . '<dt><i></i>' . $text('fetchit_widget_accepted') . '</dt><dd>' . $number($totals['accepted']) . '</dd></div>'
    . '<div><dt><i></i>' . $text('fetchit_widget_refused') . '</dt><dd>' . $number($refused) . '</dd></div>'
    . '<div><dt>' . $text('fetchit_widget_refused_share') . '</dt><dd>' . $escape($percent($refused, $total)) . '</dd></div>'
    . '</dl></div>';

$html .= '<section><h4>' . $text('fetchit_widget_reasons') . '</h4>';
if ($refused === 0) {
    $html .= '<p>' . $text('fetchit_widget_none_refused') . '</p>';
} else {
    $html .= '<ul class="fetchit-widget__reasons">';
    foreach ($reasons as $name => $label) {
        if ($totals[$name] === 0) {
            continue;
        }
        $share = $percent($totals[$name], $refused);
        $html .= '<li' . $item($name, $text($label), $number($totals[$name]),
            $text('fetchit_widget_of_refused', ['share' => $share])) . '>'
            . '<i></i><span class="fetchit-widget__name">' . $text($label)
            . (isset($hints[$name]) ? ' <small>' . $text($hints[$name]) . '</small>' : '') . '</span>'
            . '<span class="fetchit-widget__bar"><span style="width:' . $decimal($totals[$name] / $refused * 100) . '%"></span></span>'
            . '<b>' . $number($totals[$name]) . '</b> <span class="fetchit-widget__share">' . $escape($share) . '</span></li>';
    }
    $html .= '</ul>';
}
$html .= '</section>';

$highest = 1;
foreach ($days as $day) {
    $highest = max($highest, $day['accepted'] + $day['refused']);
}
$html .= '<section><div class="fetchit-widget__heading"><h4>' . $text('fetchit_widget_days') . '</h4>'
    . '<p class="fetchit-widget__legend" aria-hidden="true"><span><i></i>' . $text('fetchit_widget_accepted') . '</span>'
    . '<span><i></i>' . $text('fetchit_widget_refused') . '</span></p></div><ol class="fetchit-widget__days">';
foreach ($days as $day) {
    $html .= '<li tabindex="0"><span class="fetchit-widget__tip">' . $text('fetchit_widget_day', [
        'date' => $day['date'],
        'accepted' => $number($day['accepted']),
        'refused' => $number($day['refused']),
    ]) . '</span><span class="fetchit-widget__column" aria-hidden="true">';
    foreach (['refused', 'accepted'] as $outcome) {
        if ($day[$outcome] > 0) {
            $html .= '<span class="fetchit-widget__' . $outcome . '" style="height:' . $decimal($day[$outcome] / $highest * 100) . '%"></span>';
        }
    }
    $html .= '</span><span aria-hidden="true">' . $escape($day['date']) . '</span></li>';
}

return $wrap($html . '</ol></section>' . $footer);
