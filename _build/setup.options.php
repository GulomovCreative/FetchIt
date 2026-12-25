<?php
/** @var modX $modx */
// Shown by the installer before the package is installed or upgraded.
// The language of the manager lives in the session; the setting is only its default.
$language = isset($modx)
    ? $modx->getOption(
        'manager_language',
        isset($_SESSION) ? $_SESSION : [],
        $modx->getOption('manager_language', null, $modx->getOption('cultureKey'))
    )
    : 'en';

list($text, $button) = $language === 'ru'
    ? ['FetchIt бесплатный, и его развитие держится на обратной связи. Если пакет вам пригодился, поставьте ему звезду.', 'Поставить звезду на GitHub']
    : ['FetchIt is free and lives on feedback. If the package is useful to you, give it a star.', 'Star on GitHub'];

// The installer puts its own "choose the options" line above; there is nothing to choose here.
return '<style>#modx-setupoptions-panel{display:none}</style>'
    . '<p style="margin:0 0 12px">' . $text . '</p>'
    . '<p style="margin:0"><a href="https://github.com/GulomovCreative/FetchIt" target="_blank" rel="noopener"'
    . ' style="display:inline-block;padding:8px 14px;border-radius:3px;background:#24292f;color:#fff;text-decoration:none">'
    . '★ ' . $button . '</a></p>';
