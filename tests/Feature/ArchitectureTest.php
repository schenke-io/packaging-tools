<?php

namespace Tests\Feature;

use Pest\Factories\Attribute;
use Pest\TestSuite;
use PHPUnit\Framework\Attributes\Medium;

pest()->group('feature');

arch()
    ->expect('SchenkeIo\PackagingTools')
    ->not->toUse(['die', 'dd', 'dump', 'exit']);

// Scanning the package under coverage needs PHPUnit's medium-test time limit.
if ($testCase = TestSuite::getInstance()->tests->get(__FILE__)) {
    $testCase->attributes[] = new Attribute(Medium::class, []);
}
