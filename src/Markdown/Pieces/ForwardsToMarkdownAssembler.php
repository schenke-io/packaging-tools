<?php

namespace SchenkeIo\PackagingTools\Markdown\Pieces;

use LogicException;
use SchenkeIo\PackagingTools\Contracts\MarkdownPieceInterface;
use SchenkeIo\PackagingTools\Markdown\MarkdownAssembler;

trait ForwardsToMarkdownAssembler
{
    private ?MarkdownAssembler $assembler;

    public function __construct(?MarkdownAssembler $assembler = null)
    {
        $this->assembler = $assembler;
    }

    public function skipWrittenBy(): MarkdownAssembler
    {
        return $this->getMarkdownAssembler()->skipWrittenBy();
    }

    public function autoHeader(?string $title = null): MarkdownAssembler
    {
        return $this->getMarkdownAssembler()->autoHeader($title);
    }

    public function addMarkdown(string $filepath): MarkdownAssembler
    {
        return $this->getMarkdownAssembler()->addMarkdown($filepath);
    }

    public function addTableOfContents(): MarkdownAssembler
    {
        return $this->getMarkdownAssembler()->addTableOfContents();
    }

    public function addText(string $content): MarkdownAssembler
    {
        return $this->getMarkdownAssembler()->addText($content);
    }

    public function addContentProvider(MarkdownPieceInterface $provider): MarkdownAssembler
    {
        return $this->getMarkdownAssembler()->addContentProvider($provider);
    }

    public function badges(): Badges
    {
        return $this->getMarkdownAssembler()->badges();
    }

    public function classes(): Classes
    {
        return $this->getMarkdownAssembler()->classes();
    }

    public function tables(): Tables
    {
        return $this->getMarkdownAssembler()->tables();
    }

    /**
     * @deprecated Use addTableOfContents() instead.
     */
    public function toc(): TOC
    {
        return $this->getMarkdownAssembler()->toc();
    }

    public function skills(): Skills
    {
        return $this->getMarkdownAssembler()->skills();
    }

    public function skillOverview(): Skills
    {
        return $this->getMarkdownAssembler()->skillOverview();
    }

    public function image(string $text, string $path, string $url = ''): MarkdownAssembler
    {
        return $this->getMarkdownAssembler()->image($text, $path, $url);
    }

    public function writeMarkdown(string $filepath): void
    {
        $this->getMarkdownAssembler()->writeMarkdown($filepath);
    }

    private function getMarkdownAssembler(): MarkdownAssembler
    {
        return $this->assembler ?? throw new LogicException('This Markdown piece is not attached to a MarkdownAssembler.');
    }
}
