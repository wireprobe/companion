<?php

use Illuminate\Queue\Events\JobQueued;
use Wireprobe\Companion\Tests\Fixtures\ProbeJob;
use Wireprobe\Companion\Tests\Fixtures\ProbeMail;
use Wireprobe\Companion\Tests\Fixtures\ProbeNotification;
use Wireprobe\Companion\Tests\Fixtures\ProbeTwoChannelNotification;

beforeEach(fn () => $this->bootWith(environment: 'local'));

describe('validation', function () {
    it('carries keys, the framework\'s messages and the rules this request recorded', function () {
        $entries = componentNamed(updatePayload($this, 'fixture-contact', ['email' => 'not-an-email'], ['submit']), 'fixture-contact')['validation'];
        $byKey = collect($entries)->keyBy('key');

        expect($byKey['email']['rules'])->toBe(['Email'])
            ->and($byKey['name']['rules'])->toBe(['Required'])
            ->and($byKey['email']['messages'][0])->toBeString()->not->toBeEmpty();
    });

    it('carries no rules for errors restored on the next commit, or added by hand', function () {
        app('livewire')->flushState();
        preg_match('#wire:snapshot="([^"]+)"#', (string) $this->get('/component/fixture-contact')->getContent(), $s);
        $first = updateFromSnapshot($this, html_entity_decode($s[1], ENT_QUOTES), ['email' => 'x'], ['submit']);
        $next = updateFromSnapshot($this, $first['components'][0]['snapshot']);

        $restored = componentNamed($next['__wireprobe'], 'fixture-contact')['validation'];
        expect($restored)->not->toBeEmpty()
            ->and(collect($restored)->every(fn ($e) => ! isset($e['rules'])))->toBeTrue();

        $flagged = componentNamed(updatePayload($this, 'fixture-contact', calls: ['flag']), 'fixture-contact')['validation'];
        expect($flagged)->toBe([['key' => 'email', 'messages' => ['Flagged by hand.']]]);
    });

    it('never carries the submitted input', function () {
        $payload = updatePayload($this, 'fixture-contact', ['email' => 'secret-input-value'], ['submit']);

        expect(json_encode(componentNamed($payload, 'fixture-contact')))->not->toContain('secret-input-value');
    });
});

describe('effects', function () {
    it('names a queued job with its queue, a mail and a notification — nothing else', function () {
        $this->bootWith([
            'queue.default' => 'database',
            'queue.connections.database' => ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90],
        ], 'local');
        $effects = componentNamed(updatePayload($this, 'fixture-outbox', calls: ['send']), 'fixture-outbox')['effects'];
        $byType = collect($effects)->groupBy('type');

        // Laravel 10's JobQueued has no queue property, so no queue is reported there.
        $queue = property_exists(JobQueued::class, 'queue') ? ['queue' => 'mail'] : [];
        expect($byType['job'][0])->toBe(['type' => 'job', 'name' => ProbeJob::class] + $queue)
            ->and($byType['notification'][0]['name'])->toBe(ProbeNotification::class)
            ->and($byType['mail'])->not->toBeEmpty()
            ->and(json_encode($effects))->not->toContain('crew@example.test')->not->toContain('probe</p>');
    });

    it('reports a mail-channel notification once, as the notification, not also as a mail', function () {
        $effects = componentNamed(updatePayload($this, 'fixture-outbox', calls: ['send']), 'fixture-outbox')['effects'];

        // Laravel 10 does not name the mailable on MessageSending.
        $mail = version_compare(app()->version(), '11', '>=') ? ProbeMail::class : 'mail';
        expect(array_values(array_filter($effects, fn ($e) => $e['type'] !== 'job')))->toBe([
            ['type' => 'mail', 'name' => $mail],
            ['type' => 'notification', 'name' => ProbeNotification::class],
        ]);
    });

    it('reports a notification sent over two channels once', function () {
        $effects = componentNamed(updatePayload($this, 'fixture-outbox', calls: ['sendTwoChannels']), 'fixture-outbox')['effects'];

        expect($effects)->toBe([['type' => 'notification', 'name' => ProbeTwoChannelNotification::class]]);
    });

    it('reports a notification sent to two recipients twice: two sends', function () {
        $effects = componentNamed(updatePayload($this, 'fixture-outbox', calls: ['sendTwoRecipients']), 'fixture-outbox')['effects'];

        expect($effects)->toBe([
            ['type' => 'notification', 'name' => ProbeNotification::class],
            ['type' => 'notification', 'name' => ProbeNotification::class],
        ]);
    });

    it("names the connection's default queue for a job dispatched without one", function () {
        $this->bootWith([
            'queue.default' => 'database',
            'queue.connections.database' => ['driver' => 'database', 'table' => 'jobs', 'queue' => 'harbor', 'retry_after' => 90],
        ], 'local');
        $effects = componentNamed(updatePayload($this, 'fixture-outbox', calls: ['sendDefault']), 'fixture-outbox')['effects'];

        $queue = property_exists(JobQueued::class, 'queue') ? ['queue' => 'harbor'] : [];
        expect($effects)->toBe([['type' => 'job', 'name' => ProbeJob::class] + $queue]);
    });

    it('conforms to the contract', function () {
        expect(contractErrors(updatePayload($this, 'fixture-outbox', calls: ['send'])))->toBeNull()
            ->and(contractErrors(updatePayload($this, 'fixture-contact', ['email' => 'x'], ['submit'])))->toBeNull();
    });
});
