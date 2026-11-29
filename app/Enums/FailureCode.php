<?php

namespace App\Enums;

/**
 * Why a generation failed, in words a user can act on. Every failure is free, so the UI adds
 * "You were not charged" next to each of these.
 */
enum FailureCode: string
{
    case ContentPolicyViolation = 'content_policy_violation';
    case ValidationFailed = 'validation_failed';
    case GenerationFailed = 'generation_failed';
    case InternalError = 'internal_error';
    case ProviderUnavailable = 'provider_unavailable';
    case DailyLimitReached = 'daily_limit_reached';
    case SubmissionUnconfirmed = 'submission_unconfirmed';
    case ConfigurationError = 'configuration_error';

    public function message(): string
    {
        return match ($this) {
            self::ContentPolicyViolation => 'Pixelforge rejected this prompt. Try rewording it.',
            self::ValidationFailed => 'Pixelforge could not accept these settings.',
            self::GenerationFailed => 'Pixelforge could not produce an image for this prompt.',
            self::InternalError => 'Pixelforge had a problem while generating. Trying again usually works.',
            self::ProviderUnavailable => 'Pixelforge is overloaded right now. Try again in a few minutes.',
            self::DailyLimitReached => "Pixelforge's daily limit is used up. Try again after midnight UTC.",
            self::SubmissionUnconfirmed => 'Pixelforge never confirmed this generation.',
            self::ConfigurationError => 'We could not submit this generation because of a problem on our side.',
        };
    }

    /**
     * The user-facing reason for a stored failure code, falling back to a generic sentence for codes
     * Pixelforge adds later.
     */
    public static function messageFor(?string $code): string
    {
        return self::tryFrom((string) $code)?->message() ?? 'The generation failed.';
    }
}
