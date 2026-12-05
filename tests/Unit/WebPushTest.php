<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\WebPush;
use PHPUnit\Framework\TestCase;

final class WebPushTest extends TestCase
{
    /** RFC 8291, annexe A : clés, sel et résultat attendus, octet pour octet. */
    public function testEncryptionMatchesRfc8291Vector(): void
    {
        $asPrivate = openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1', 'd' => WebPush::b64uDecode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw')]]);
        $this->assertNotFalse($asPrivate);
        $body = WebPush::encrypt(
            'When I grow up, I want to be a watermelon',
            'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4',
            'BTBZMqHH6r4Tts7J_aSIgg',
            $asPrivate,
            WebPush::b64uDecode('DGv6ra1nlYgDCS1FRnbzlw'),
        );
        $this->assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            WebPush::b64u($body),
        );
    }

    public function testVapidTokenVerifiesWithPublicKey(): void
    {
        $keys = WebPush::generateKeys();
        $push = new WebPush($keys['public'], $keys['private'], 'mailto:noreply@kibarouconstruction.com');
        $header = $push->authorization('https://fcm.googleapis.com/fcm/send/abc', 1_000_000);
        $this->assertMatchesRegularExpression('/^vapid t=[\w-]+\.[\w-]+\.[\w-]+, k=' . preg_quote($keys['public'], '/') . '$/', $header);
        preg_match('/t=([\w-]+)\.([\w-]+)\.([\w-]+)/', $header, $m);
        $claims = json_decode(WebPush::b64uDecode($m[2]), true);
        $this->assertSame(['aud' => 'https://fcm.googleapis.com', 'exp' => 1_000_000 + 43200, 'sub' => 'mailto:noreply@kibarouconstruction.com'], $claims);

        // R||S → DER pour vérifier avec OpenSSL.
        $raw = WebPush::b64uDecode($m[3]);
        $this->assertSame(64, strlen($raw));
        $int = static function (string $x): string {
            $x = ltrim($x, "\0");
            if ($x === '' || ord($x[0]) & 0x80) {
                $x = "\0" . $x;
            }
            return "\x02" . chr(strlen($x)) . $x;
        };
        $seq = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
        $der = "\x30" . chr(strlen($seq)) . $seq;
        $public = openssl_pkey_get_details(openssl_pkey_get_private($keys['private']))['key'];
        $this->assertSame(1, openssl_verify($m[1] . '.' . $m[2], $der, $public, OPENSSL_ALGO_SHA256));
    }

    /** Un abonnement défectueux (octet nul, clés invalides) donne 0 sans interrompre le lot, ni réseau. */
    public function testBrokenSubscriptionDoesNotAbortBatch(): void
    {
        $keys = WebPush::generateKeys();
        $push = new WebPush($keys['public'], $keys['private'], 'mailto:test@kibarou.test');
        $ec = openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']))['ec'];
        $good = ['p256dh' => WebPush::b64u("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)), 'auth' => WebPush::b64u(random_bytes(16)), 'payload' => '{}', 'ttl' => 60, 'urgency' => 'normal'];
        $this->assertSame([0, 0], $push->send([
            ['endpoint' => "https://fcm.googleapis.com/x\0y", ...$good],
            ['endpoint' => 'https://fcm.googleapis.com/x', ...$good, 'p256dh' => 'invalide'],
        ]));
    }

    public function testRejectsInvalidSubscriptionKeys(): void
    {
        $this->expectException(\RuntimeException::class);
        WebPush::encrypt('x', WebPush::b64u(random_bytes(65)), WebPush::b64u(random_bytes(16)));
    }
}
