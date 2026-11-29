<?php

namespace App\Accounts;

/**
 * Pixelforge echoes the prompt, reference images and image URL inside every generation webhook.
 * Once the owner has deleted their account, those fields are blanked in the stored payload.
 * Everything that money depends on (ids, status, rates, usage, timestamps) is left as received.
 */
final class WebhookPayloadRedactor
{
    public static function redact(string $payload): string
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded) || ! is_array($decoded['data']['object'] ?? null)) {
            return $payload;
        }

        $object = $decoded['data']['object'];

        foreach (['prompt' => '', 'reference_images' => [], 'image_url' => null, 'image_url_expires_at' => null] as $field => $blank) {
            if (array_key_exists($field, $object)) {
                $object[$field] = $blank;
            }
        }

        $decoded['data']['object'] = $object;

        return (string) json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
