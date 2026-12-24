<?php
/*
 * The page of FetchItTest::testARedirectOfTheSecondFormIsNotLost: two
 * FetchIt calls process a POST, and the second one redirects and ends the
 * request. Prints the forms plugins on OnFetchItAfterProcess were told of.
 */

require __DIR__ . '/bootstrap.php';

class RedirectedFetchIt extends FetchIt
{
    protected function sentHeaders()
    {
        return ['Location: https://example.com/'];
    }
}

$modx = new modX();
$modx->options['fetchit.protection'] = false;
$modx->plugins['OnFetchItAfterProcess'][] = function (array $params) {
    fwrite(STDOUT, $params['action'] . ' ');
};
$modx->snippets['First'] = new FakeSnippet('First', function () {
    return '{"success":true}';
});
$modx->snippets['Second'] = new FakeSnippet('Second', function () {
    exit;
});
$_POST = ['email' => 'a@b.c'];
foreach (['First', 'Second'] as $name) {
    $fetchit = new RedirectedFetchIt($modx);
    $fetchit->storeActionProperties($name, ['snippet' => $name]);
    $fetchit->processPage($name, []);
}
