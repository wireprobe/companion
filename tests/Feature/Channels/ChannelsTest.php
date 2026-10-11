<?php

use Composer\InstalledVersions;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Wireprobe\Companion\Channels\Emission;
use Wireprobe\Companion\Tests\Fixtures\FixtureServiceProvider;

beforeEach(fn () => $this->bootWith(environment: 'local'));

describe('channel A — the Livewire update response', function () {
    it('appends a conforming payload under __wireprobe, last', function () {
        $response = livewireUpdate($this)->assertOk();
        $json = $response->json();

        expect(array_key_last($json))->toBe('__wireprobe')
            ->and(contractErrors($json['__wireprobe']))->toBeNull()
            ->and($json['__wireprobe'])->toMatchArray(['v' => 1, 'phase' => 'update'])
            ->and($json['components'][0]['snapshot'])->toBeString();
    });

    it('reports the versions the client cannot know', function () {
        $app = livewireUpdate($this)->json('__wireprobe.app');

        expect($app['livewire'])->toBe(ltrim((string) InstalledVersions::getPrettyVersion('livewire/livewire'), 'v'))
            ->and($app['laravel'])->toBe(app()->version())
            ->and($app['php'])->toBe(PHP_VERSION)
            ->and($app['env'])->toBe('local')
            ->and($app)->toHaveKey('debug');
    });

    it('fits the companion version in the client\'s version cap', function () {
        $companion = livewireUpdate($this)->json('__wireprobe.companion');

        expect($companion)->toBeString()->and(mb_strlen($companion))->toBeLessThanOrEqual(32);
    });

    it('gives every payload its own id', function () {
        expect(livewireUpdate($this)->json('__wireprobe.id'))
            ->not->toBe(livewireUpdate($this)->json('__wireprobe.id'));
    });

    it('leaves the document channel out of the update response', function () {
        expect((string) livewireUpdate($this)->getContent())->not->toContain('data-wireprobe');
    });
});

describe('channel B — the HTML document', function () {
    it('injects one conforming block before the last </body>', function () {
        $html = (string) $this->get('/page')->assertOk()->getContent();
        $payload = documentPayload($html);

        expect(documentBlockCount($html))->toBe(1)
            ->and(contractErrors($payload))->toBeNull()
            ->and($payload)->toMatchArray(['v' => 1, 'phase' => 'boot'])
            ->and(strpos($html, 'data-wireprobe'))->toBeLessThan(strripos($html, '</body>'));
    });

    it('finds </body> in any case', function () {
        expect(documentPayload((string) $this->get('/upper')->getContent()))->not->toBeNull();
    });

    it('leaves everything else byte for byte', function () {
        $html = (string) $this->get('/plain')->getContent();
        $without = (string) preg_replace('#<script type="application/json" data-wireprobe>.*?</script>\n#s', '', $html);

        expect($without)->toBe(FixtureServiceProvider::DOCUMENT);
    });

    it('never injects into a response that is not an HTML document', function (string $uri) {
        expect((string) $this->get($uri)->getContent())->not->toContain('data-wireprobe');
    })->with([
        'JSON' => '/json',
        'a redirect' => '/redirect',
        'HTML without </body>' => '/no-body',
        'a download' => '/download',
        'a 304' => '/not-modified',
    ]);

    it('never injects into a streamed response', function () {
        $response = $this->get('/streamed');

        expect($response->baseResponse)->toBeInstanceOf(StreamedResponse::class)
            ->and($response->streamedContent())->not->toContain('data-wireprobe');
    });

    it('never leaves a block in a response a shared cache may store', function (string $uri) {
        $response = $this->get($uri);

        // The invariant is on the FINAL headers: an older Livewire can overwrite a
        // route's `public` with its own no-store, and then the block is allowed.
        if (Emission::shareable($response->baseResponse)) {
            expect((string) $response->getContent())->not->toContain('data-wireprobe');
        } else {
            expect($response->headers->get('Cache-Control'))->toContain('no-store');
        }
    })->with(['Cache-Control public' => '/public', 'Cache-Control s-maxage' => '/s-maxage']);
});

describe('script-safe encoding', function () {
    it('cannot close the element it sits in, and still decodes to the same value', function () {
        $hostile = ['s' => "</script><!-- & \u{2028}\u{2029} '\"", 'v' => 1];
        $encoded = Emission::scriptSafe($hostile);

        expect($encoded)->not->toContain('<')->not->toContain('>')->not->toContain('&')
            ->not->toContain("\u{2028}")->not->toContain("\u{2029}")
            ->and(json_decode($encoded, true))->toBe($hostile);
    });
});
