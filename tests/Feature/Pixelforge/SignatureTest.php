<?php

use App\Pixelforge\Signature;

function signer(string $secret = 'whsec_test_secret'): Signature
{
    return new Signature($secret, 300);
}

it('accepts a body signed with our secret', function () {
    $header = signer()->sign('{"id":"evt_1"}', now()->getTimestamp());

    expect(signer()->verify('{"id":"evt_1"}', $header))->toBeTrue();
});

it('matches the format and digest in the docs', function () {
    // hex HMAC-SHA256 of "<t>.<body>" keyed with the secret.
    $expected = hash_hmac('sha256', '1762265009.{}', 'whsec_test_secret');

    expect(signer()->sign('{}', 1762265009))->toBe("t=1762265009,v1={$expected}");
});

it('rejects anything not signed by Pixelforge just now', function (Closure $header, string $body) {
    expect(signer()->verify($body, $header()))->toBeFalse();
})->with([
    'no header' => [fn () => null, '{}'],
    'empty header' => [fn () => '', '{}'],
    'wrong secret' => [fn () => signer('whsec_other')->sign('{}', now()->getTimestamp()), '{}'],
    'body changed after signing' => [fn () => signer()->sign('{"amount":1}', now()->getTimestamp()), '{"amount":9}'],
    'six minutes old' => [fn () => signer()->sign('{}', now()->subMinutes(6)->getTimestamp()), '{}'],
    'six minutes in the future' => [fn () => signer()->sign('{}', now()->addMinutes(6)->getTimestamp()), '{}'],
    'garbage' => [fn () => 'not a signature', '{}'],
    'no v1' => [fn () => 't='.now()->getTimestamp(), '{}'],
    'timestamp not a number' => [fn () => 't=soon,v1='.hash_hmac('sha256', 'soon.{}', 'whsec_test_secret'), '{}'],
]);

it('accepts a signature right at the edge of the tolerance', function () {
    $header = signer()->sign('{}', now()->subSeconds(300)->getTimestamp());

    expect(signer()->verify('{}', $header))->toBeTrue();
});

it('fails closed when no secret is configured', function () {
    $unsigned = new Signature('', 300);

    // Even a header computed with the empty key must not pass.
    expect($unsigned->verify('{}', $unsigned->sign('{}', now()->getTimestamp())))->toBeFalse();
});
