<?php

namespace Tests\Unit\Exceptions;

pest()->group('unit');

use SchenkeIo\PackagingTools\Exceptions\PackagingToolException;

it('can create pathDetectionFailed exception', function () {
    $exception = PackagingToolException::pathDetectionFailed('test');
    expect($exception->getMessage())->toContain('Could not detect path for badge type: test');
});
