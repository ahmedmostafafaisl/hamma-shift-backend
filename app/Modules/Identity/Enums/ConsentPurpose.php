<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/** ADR-007 consent purposes. Terms are accepted at sign-up; the others are managed by the user. */
enum ConsentPurpose: string
{
    case TermsPrivacy = 'terms_privacy';
    case HealthProfile = 'health_profile';
    case SosShare = 'sos_share';
    case EmergencyContacts = 'emergency_contacts';

    /** @return list<self> purposes the user grants and withdraws through /me/consents */
    public static function managed(): array
    {
        return [self::HealthProfile, self::SosShare, self::EmergencyContacts];
    }

    /** Version of the text the user agrees to (config; texts pending legal review). */
    public function currentVersion(): string
    {
        $version = config("identity.consent_versions.{$this->value}");

        return is_string($version) && $version !== '' ? $version : (string) config('identity.terms_version');
    }
}
