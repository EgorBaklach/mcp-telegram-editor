<?php namespace App\Mixins;

use App\Dispatchers\Source\AbstractDispatcher;
use Closure;
use Dom\HTMLDocument;
use Magistrale\Contracts\MixinInterface;
use Psr\Http\Message\ResponseInterface;
use SimpleXMLElement;

abstract class AbstractMixin implements MixinInterface
{
    public function dom(): Closure
    {
        return function(ResponseInterface $response): HTMLDocument
        {
            return HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR);
        };
    }

    public function xml(): Closure
    {
        return function(ResponseInterface $response): SimpleXMLElement
        {
            return simplexml_load_string($response->getBody(), SimpleXMLElement::class, LIBXML_NOCDATA);
        };
    }

    public function detail(): Closure
    {
        return function(string $description): ?string
        {
            /** @var AbstractDispatcher $this */ return mb_strlen($description) >= $this->client->config['criteria']['min_length'] && !$this->stopWords($description) ? $description : null;
        };
    }

    public function stopWords(): Closure
    {
        return function(string $text): bool
        {
            /** @var AbstractDispatcher $this */ return array_any($this->client->config['criteria']['stop_words'], str_contains(mb_strtolower($text), ?));
        };
    }

    public function hash(): Closure
    {
        return function(?string ...$parts): string
        {
            return $parts |> array_map(fn(?string $p): string => trim((string) $p), ?) |> implode('|', ?) |> mb_strtolower(...) |> md5(...);
        };
    }

    public function clean(): Closure
    {
        return function(mixed $html = null, bool $multiline = false): ?string
        {
            return $html ? $html |> strip_tags(...) |> html_entity_decode(?, ENT_QUOTES | ENT_HTML5, 'UTF-8') |> preg_replace($multiline ? '/[ \t]+/u' : '/\s+/u', ' ', ?) |> mb_trim(...) : null;
        };
    }

    abstract public function catalog(): Closure;

    abstract public function rss(): Closure;

    abstract public function description(): Closure;

    abstract public function preview(): Closure;
}
