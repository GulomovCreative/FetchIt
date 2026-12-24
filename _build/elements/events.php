<?php

return [
    // Plugins can refuse a submission before FormIt or the processing
    // snippet runs (see FetchItGuard::check()).
    'OnFetchItBeforeProcess' => [],
    // Tells plugins how the processing ended (see FetchIt::afterProcess()).
    'OnFetchItAfterProcess' => [],
];
