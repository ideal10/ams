<?php

namespace Tests\Bridge\Support;

use Dom\HTMLDocument;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use PHPUnit\Framework\Assert;

/**
 * Somebody's browser, without JavaScript: it keeps each site's cookies apart,
 * follows every redirect and fills in the forms of the page it is on.
 */
final class Browser
{
    /** Financiero's home page needs a whole database: being sent there is enough. */
    private const array NOT_OPENED = ['/principal/inicio'];

    private const int MAX_REDIRECTS = 10;

    /** Where it is. */
    public string $url = '';

    public int $status = 0;

    /** @var list<string> every address it asked for, in order */
    public array $visited = [];

    private string $html = '';

    /** @var array<string, CookieJar> by host and port */
    private array $cookies = [];

    public function open(string $url): self
    {
        return $this->request('GET', $url);
    }

    /**
     * Sends the form of this page whose action has this path, with what it
     * already carries and these fields.
     *
     * @param  array<string, string>  $fields
     */
    public function submit(string $path, array $fields): self
    {
        foreach ($this->document()->querySelectorAll('form') as $form) {
            $action = (string) $form->getAttribute('action');

            if (str_ends_with((string) parse_url($action, PHP_URL_PATH), $path)) {
                $carried = [];
                foreach ($form->querySelectorAll('input[type=hidden]') as $input) {
                    $carried[$input->getAttribute('name')] = (string) $input->getAttribute('value');
                }

                return $this->post($action, [...$carried, ...$fields]);
            }
        }

        Assert::fail("{$this->url} has no form to {$path}: {$this->text()}");
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function post(string $url, array $fields): self
    {
        return $this->request('POST', $url, $fields);
    }

    public function follow(string $link): self
    {
        foreach ($this->document()->querySelectorAll('a') as $anchor) {
            if (self::squeeze($anchor->textContent) === $link) {
                return $this->open((string) $anchor->getAttribute('href'));
            }
        }

        Assert::fail("{$this->url} has no link \"{$link}\": {$this->text()}");
    }

    /**
     * What the person reads.
     */
    public function text(): string
    {
        return self::squeeze($this->document()->body->textContent ?? '');
    }

    public function path(): string
    {
        return (string) parse_url($this->url, PHP_URL_PATH);
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        return json_decode($this->html, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * What an Inertia page was given.
     *
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $page = $this->document()->querySelector('script[data-page]');
        Assert::assertNotNull($page, "{$this->url} is not an Inertia page: {$this->text()}");

        return json_decode($page->textContent, true, flags: JSON_THROW_ON_ERROR)['props'];
    }

    /**
     * @param  array<string, mixed>|null  $fields
     */
    private function request(string $method, string $url, ?array $fields = null): self
    {
        $from = $this->url;

        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $this->url = $from === '' ? $url : (string) UriResolver::resolve(new Uri($from), new Uri($url));

            if (in_array($this->path(), self::NOT_OPENED, true)) {
                [$this->status, $this->html] = [0, ''];

                return $this;
            }

            $this->visited[] = $this->url;
            $response = (new Client)->request($method, $this->url, [
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => 60,
                'cookies' => $this->cookies[parse_url($this->url, PHP_URL_HOST).':'.parse_url($this->url, PHP_URL_PORT)] ??= new CookieJar,
                'headers' => array_filter(['Referer' => $from, 'Sec-Fetch-Site' => $method === 'POST' ? 'same-origin' : null]),
                ...($method === 'POST' ? ['form_params' => $fields ?? []] : []),
            ]);
            [$this->status, $this->html] = [$response->getStatusCode(), (string) $response->getBody()];

            if (! $response->hasHeader('Location')) {
                return $this;
            }

            [$method, $from, $url] = ['GET', $this->url, $response->getHeaderLine('Location')];
        }

        Assert::fail('Redirected without end: '.implode(' -> ', array_slice($this->visited, -self::MAX_REDIRECTS)));
    }

    private function document(): HTMLDocument
    {
        return HTMLDocument::createFromString($this->html, LIBXML_NOERROR);
    }

    private static function squeeze(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
