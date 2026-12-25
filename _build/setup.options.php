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
    ? ['FetchIt бесплатный, и его развитие держится на обратной связи. Если пакет вам пригодился, поставьте ему звезду на GitHub. Заранее спасибо!', 'Поставить звезду']
    : ['FetchIt is free and lives on feedback. If the package is useful to you, give it a star on GitHub. Thanks in advance!', 'Give a star'];

// The installer puts its own "choose the options" line above; there is nothing to choose here.
// The text and the button borrow the look of that line and of the buttons of the manager.
return '<style>#modx-setupoptions-panel{display:none}</style>'
    . '<p style="margin:0 0 15px;color:#53595f;line-height:1.5">' . $text . '</p>'
    . '<p style="margin:0"><a class="x-btn x-btn-small" href="https://github.com/GulomovCreative/FetchIt"'
    . ' target="_blank" rel="noopener" style="display:inline-block;color:inherit;text-decoration:none">'
    . '★ ' . $button . '</a></p>';
