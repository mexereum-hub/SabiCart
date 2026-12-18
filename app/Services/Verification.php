<?php

namespace App\Services;

// Orchestrates Korapay KYB (CAC) and KYC (BVN) verification and turns provider
// responses into a small persisted outcome. Raw BVNs never leave this method
// except as a masked value: only the last 4 digits are kept.
class Verification
{
    public const STATUSES = ['unverified', 'pending', 'verified', 'failed'];

    public static function normalizeCac(string $value): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', trim($value)));
    }

    public static function maskBvn(string $bvn): string
    {
        $digits = preg_replace('/\D+/', '', $bvn);

        return str_repeat('*', 7).substr((string) $digits, -4);
    }

    public static function run(string $businessType, array $data): array
    {
        return $businessType === 'registered'
            ? self::runKyb($data)
            : self::runKyc($data);
    }

    private static function runKyb(array $data): array
    {
        $cac = self::normalizeCac((string) ($data['cac_number'] ?? ''));
        $submittedName = trim((string) ($data['business_name'] ?? '')) ?: null;
        $base = ['name' => $submittedName, 'reference' => null, 'id_masked' => $cac];

        if (! Korapay::configured()) {
            return self::result('pending', 'Korapay verification is not configured yet. Your details were saved and the platform team will review your verification.', $base);
        }

        try {
            $json = Korapay::verifyCac($cac, $submittedName);
        } catch (KorapayException $e) {
            if ($e->isRejection()) {
                return self::result('failed', $e->getMessage(), $base);
            }

            return self::result('pending', 'Verification could not be completed right now. Your details were saved and the platform team will follow up.', $base);
        } catch (\Throwable) {
            return self::result('pending', 'Verification could not be completed right now. Your details were saved and the platform team will follow up.', $base);
        }

        $payload = $json['data'];
        $reference = trim((string) ($payload['reference'] ?? '')) ?: null;
        $name = trim((string) ($payload['name'] ?? '')) ?: null;
        $registeredNumber = trim((string) ($payload['registration_number'] ?? '')) ?: null;
        if ($name === null && $registeredNumber === null && $reference === null) {
            return self::result('failed', 'Korapay could not confirm this CAC record. Check the number and try again.', $base);
        }

        $companyStatus = strtoupper(trim((string) ($payload['company_status'] ?? '')));
        $masked = self::normalizeCac((string) ($registeredNumber ?? $cac)) ?: $cac;
        if ($companyStatus !== '' && $companyStatus !== 'ACTIVE') {
            return self::result('failed', 'This CAC record is not active (status: '.$companyStatus.'). Only active registered businesses can be verified.', [
                'name' => $name ?? $submittedName,
                'reference' => $reference,
                'id_masked' => $masked,
            ]);
        }
        if ($name === null || $registeredNumber === null || $companyStatus === '') {
            return self::result('failed', 'Korapay returned an incomplete CAC record. Check the registration number and try again.', [
                'name' => $name ?? $submittedName,
                'reference' => $reference,
                'id_masked' => $masked,
            ]);
        }

        return self::result('verified', null, [
            'name' => $name,
            'reference' => $reference,
            'id_masked' => self::normalizeCac((string) ($registeredNumber ?? $cac)) ?: $cac,
        ]);
    }

    private static function runKyc(array $data): array
    {
        $bvn = (string) preg_replace('/\D+/', '', (string) ($data['bvn'] ?? ''));
        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        $dob = trim((string) ($data['date_of_birth'] ?? ''));
        $submittedName = trim($firstName.' '.$lastName) ?: null;
        $base = ['name' => $submittedName, 'reference' => null, 'id_masked' => self::maskBvn($bvn)];

        if (! Korapay::configured()) {
            return self::result('pending', 'Korapay verification is not configured yet. Your details were saved and the platform team will review your verification.', $base);
        }

        try {
            $json = Korapay::verifyBvn($bvn, $firstName, $lastName, $dob);
        } catch (KorapayException $e) {
            if ($e->isRejection()) {
                return self::result('failed', $e->getMessage(), $base);
            }

            return self::result('pending', 'Verification could not be completed right now. Your details were saved and the platform team will follow up.', $base);
        } catch (\Throwable) {
            return self::result('pending', 'Verification could not be completed right now. Your details were saved and the platform team will follow up.', $base);
        }

        $payload = $json['data'];
        $reference = trim((string) ($payload['reference'] ?? '')) ?: null;
        $validation = $payload['validation'] ?? null;
        $labels = ['first_name' => 'first name', 'last_name' => 'last name', 'date_of_birth' => 'date of birth'];
        $checked = 0;
        $mismatch = [];
        if (is_array($validation)) {
            foreach ($labels as $key => $label) {
                if (is_array($validation[$key] ?? null) && array_key_exists('match', $validation[$key])) {
                    $checked++;
                    if ($validation[$key]['match'] !== true) {
                        $mismatch[] = $label;
                    }
                }
            }
        }
        if ($mismatch) {
            return self::result('failed', 'The BVN details do not match the record for the '.implode(', ', $mismatch).'. Check your name and date of birth and try again.', array_merge($base, ['reference' => $reference]));
        }

        if ($checked < count($labels)) {
            // No (or partial) validation block returned: compare the identity
            // fields returned by Korapay ourselves before accepting the check.
            $returnedFirst = self::norm((string) ($payload['first_name'] ?? ''));
            $returnedLast = self::norm((string) ($payload['last_name'] ?? ''));
            $returnedDob = substr((string) ($payload['date_of_birth'] ?? ''), 0, 10);
            if ($returnedFirst === '' || $returnedLast === '') {
                return self::result('failed', 'Korapay could not confirm this BVN record. Check the number and try again.', array_merge($base, ['reference' => $reference]));
            }
            $fieldMismatch = [];
            if ($checked < 1 || ! isset($validation['first_name'])) {
                if (self::norm($firstName) !== $returnedFirst) {
                    $fieldMismatch[] = 'first name';
                }
            }
            if ($checked < 1 || ! isset($validation['last_name'])) {
                if (self::norm($lastName) !== $returnedLast) {
                    $fieldMismatch[] = 'last name';
                }
            }
            if ($checked < 1 || ! isset($validation['date_of_birth'])) {
                if ($returnedDob !== '' && $returnedDob !== $dob) {
                    $fieldMismatch[] = 'date of birth';
                }
            }
            if ($fieldMismatch) {
                return self::result('failed', 'The BVN details do not match the record for the '.implode(', ', $fieldMismatch).'. Check your name and date of birth and try again.', array_merge($base, ['reference' => $reference]));
            }
        }

        $verifiedFirst = trim((string) ($payload['first_name'] ?? $firstName));
        $verifiedLast = trim((string) ($payload['last_name'] ?? $lastName));
        $name = trim($verifiedFirst.' '.$verifiedLast) ?: $submittedName;

        return self::result('verified', null, [
            'name' => $name,
            'reference' => $reference,
            'id_masked' => self::maskBvn($bvn),
        ]);
    }

    private static function norm(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $value)));
    }

    private static function result(string $status, ?string $message, array $extra): array
    {
        return array_merge([
            'status' => $status,
            'message' => $message,
            'name' => null,
            'reference' => null,
            'id_masked' => null,
        ], $extra);
    }
}
