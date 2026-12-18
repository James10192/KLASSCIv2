<?php

namespace Tests\Unit\Services;

use App\Services\SsoTokenVerifier;
use App\Support\SsoClaim;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\BackupStaticProperties;
use RuntimeException;
use Tests\TestCase;

/**
 * Security-critical: these tests guard the cross-app SSO verification logic.
 *
 * Uses a fixed secret set in configuration (services.group_sso.secret).
 */
#[BackupGlobals(false)]
#[BackupStaticProperties(false)]
class SsoTokenVerifierTest extends TestCase
{
    private const SECRET = 'test_secret_64_chars_long_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx';

    private SsoTokenVerifier $verifier;

    protected function setUp(): void
    {
        parent::setUp();
        // Le verificateur lit la configuration, jamais env() : sous
        // config:cache, env() rend null hors de config/.
        config(['services.group_sso.secret' => self::SECRET]);
        $this->verifier = new SsoTokenVerifier();
    }

    public function test_verify_accepts_valid_token(): void
    {
        $claims = [
            SsoClaim::USER_EMAIL => 'fixture@example.test',
            SsoClaim::EXP => time() + 120,
        ];

        $this->assertSame($claims, $this->verifier->verify($this->makeToken($claims)));
    }

    public function test_verify_rejects_expired_token(): void
    {
        $token = $this->makeToken([
            SsoClaim::USER_EMAIL => 'admin@rostan.ci',
            SsoClaim::EXP => time() - 60,
        ]);

        $this->assertNull($this->verifier->verify($token));
    }

    public function test_verify_rejects_tampered_signature(): void
    {
        $valid = $this->makeToken([SsoClaim::EXP => time() + 120]);

        $tampered = substr($valid, 0, -4) . 'xxxx';

        $this->assertNull($this->verifier->verify($tampered));
    }

    public function test_verify_rejects_tampered_payload(): void
    {
        $valid = $this->makeToken([SsoClaim::USER_EMAIL => 'original@test.ci', SsoClaim::EXP => time() + 120]);

        [$payloadB64, $sig] = explode('.', $valid);
        $decoded = json_decode($this->base64UrlDecode($payloadB64), true);
        $decoded[SsoClaim::USER_EMAIL] = 'attacker@test.ci';
        $tampered = $this->base64UrlEncode(json_encode($decoded)) . '.' . $sig;

        $this->assertNull($this->verifier->verify($tampered));
    }

    public function test_verify_rejects_malformed_token(): void
    {
        $this->assertNull($this->verifier->verify(''));
        $this->assertNull($this->verifier->verify('not-a-token'));
        $this->assertNull($this->verifier->verify('a.b.c'));
        $this->assertNull($this->verifier->verify('onlypayload'));
    }

    public function test_verify_rejects_token_without_exp(): void
    {
        $token = $this->makeToken([SsoClaim::USER_EMAIL => 'test@test.ci']);

        $this->assertNull($this->verifier->verify($token));
    }

    public function test_verify_rejects_token_with_different_secret(): void
    {
        $token = $this->signWithSecret(
            ['foo' => 'bar', SsoClaim::EXP => time() + 120],
            'different_secret_64_chars_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'
        );

        $this->assertNull($this->verifier->verify($token));
    }

    public function test_verify_throws_when_secret_missing(): void
    {
        config(['services.group_sso.secret' => null]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('GROUP_SSO_SHARED_SECRET');
        $this->verifier->verify($this->makeToken([SsoClaim::EXP => time() + 120]));
    }

    public function test_verify_throws_when_secret_too_short(): void
    {
        config(['services.group_sso.secret' => str_repeat('x', 31)]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('at least 32 chars');
        $this->verifier->verify($this->makeToken([SsoClaim::EXP => time() + 120]));
    }

    // ─── Helpers mirroring the signer side ──────────────────────────

    private function makeToken(array $claims): string
    {
        return $this->signWithSecret($claims, self::SECRET);
    }

    private function signWithSecret(array $claims, string $secret): string
    {
        $payloadB64 = $this->base64UrlEncode(json_encode($claims));
        $signature = hash_hmac('sha256', $payloadB64, $secret);
        return $payloadB64 . '.' . $signature;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $padded = str_pad($data, strlen($data) + (4 - strlen($data) % 4) % 4, '=');
        return base64_decode(strtr($padded, '-_', '+/'));
    }
}
