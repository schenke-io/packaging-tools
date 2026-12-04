<?php

namespace SchenkeIo\PackagingTools\Tests\Unit\Enums;

use PUGX\Poser\Render\SvgForTheBadgeRenderer;
use SchenkeIo\PackagingTools\Enums\BadgeStyle;

pest()->group('unit');

test('BadgeStyle creates a for-the-badge renderer', function () {
    $renderer = BadgeStyle::ForTheBadge->render();
    expect($renderer)->toBeInstanceOf(SvgForTheBadgeRenderer::class);
});
