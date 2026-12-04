<?php

pest()->group('unit');

use Illuminate\Filesystem\Filesystem;
use Mockery\MockInterface;
use PUGX\Poser\Poser;
use SchenkeIo\PackagingTools\Badges\MakeBadge;
use SchenkeIo\PackagingTools\Enums\BadgeStyle;
use SchenkeIo\PackagingTools\Setup\ProjectContext;

it('propagates renderer failures instead of falling back', function () {
    $filesystem = Mockery::mock(Filesystem::class);
    $filesystem->shouldReceive('isDirectory')->andReturn(true);
    $filesystem->shouldReceive('exists')->andReturn(true);
    $filesystem->shouldReceive('get')->andReturn('{}');

    $projectContext = new ProjectContext($filesystem);

    /** @var MakeBadge|MockInterface $makeBadge */
    $makeBadge = Mockery::mock(MakeBadge::class, ['subject', 'status', 'color', $projectContext])->makePartial();
    $makeBadge->shouldAllowMockingProtectedMethods();

    $poserMock = Mockery::mock(Poser::class);
    $poserMock->shouldReceive('generate')->once()->andThrow(new InvalidArgumentException('fail'));

    $makeBadge->shouldReceive('getPoser')
        ->once()
        ->andReturn($poserMock);

    $makeBadge->store('path.svg', BadgeStyle::ForTheBadge);

    expect(true)->toBeTrue();
})->throws(InvalidArgumentException::class, 'fail');
