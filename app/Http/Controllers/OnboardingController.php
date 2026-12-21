<?php

namespace App\Http\Controllers;

use App\Services\SetupProgress;
use App\Services\Shipping;
use App\Services\StorefrontTheme;
use App\Services\Verification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class OnboardingController extends Controller
{
    private function store(Request $r): object
    {
        abort_unless($r->user()?->enabled && $r->user()->role === 'merchant' && $r->user()->store_id, 403);

        return DB::table('stores')->where('id', $r->user()->store_id)->first() ?? abort(403);
    }

    private function audit(Request $r, string $action, int $storeId, ?string $target = null): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $r->user()->id, 'store_id' => $storeId, 'action' => $action,
            'target' => $target, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function form(Request $r)
    {
        $s = $this->store($r);

        $status = $s->verification_status ?: 'unverified';
        $statusLabel = ['verified' => 'Verified', 'pending' => 'Pending review', 'failed' => 'Verification failed', 'unverified' => 'Not started'][$status] ?? ucfirst($status);
        $homeState = Shipping::merchantState($s);
        $coverage = $homeState ? array_merge([$homeState], Shipping::shipStates($s)) : [];
        $color = StorefrontTheme::color($s);
        $currentState = old('state', $homeState);
        $currentColor = StorefrontTheme::normalize(old('storefront_color', $color)) ?? $color;
        $selectedShip = old('ship_states', array_values(array_unique(array_merge($currentState ? [$currentState] : [], Shipping::shipStates($s)))));
        $selectedShip = is_array($selectedShip) ? $selectedShip : [];
        if ($currentState) {
            $selectedShip = array_values(array_unique(array_merge([$currentState], $selectedShip)));
        }
        $currentType = old('business_type', $s->business_type ?: 'registered');
        if (! in_array($currentType, ['registered', 'individual'], true)) {
            $currentType = 'registered';
        }

        return view('onboarding', [
            'store' => $s,
            'statesList' => Shipping::STATES,
            'presets' => StorefrontTheme::presets(),
            'shipStates' => Shipping::shipStates($s),
            'selectedColor' => $color,
            'onboarded' => $s->onboarded_at !== null,
            'verified' => ($s->verification_status ?? '') === 'verified',
            'status' => $status,
            'statusLabel' => $statusLabel,
            'homeState' => $homeState,
            'coverage' => $coverage,
            'color' => $color,
            'currentState' => $currentState,
            'currentColor' => $currentColor,
            'selectedShip' => $selectedShip,
            'palette' => StorefrontTheme::palette($currentColor),
            'currentType' => $currentType,
            'isRegistered' => $currentType === 'registered',
            'cacValue' => old('cac_number', $s->business_registration_number),
            'steps' => SetupProgress::steps($r->user(), $s),
        ]);
    }

    // Initial onboarding (profile + verification) or, once onboarded, a
    // profile-only update (address, delivery regions, storefront colour).
    public function save(Request $r)
    {
        $s = $this->store($r);
        if ($s->onboarded_at !== null) {
            return $this->saveProfile($r, $s);
        }

        $this->normalizeBusinessInput($r);
        $validator = Validator::make($r->all(), $this->profileRules() + $this->verificationRules($r->input('business_type')), $this->messages());
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($this->safeOld($r));
        }
        $v = $validator->validated();
        $profile = $this->profileFromInput($v);
        if (is_string($profile)) {
            return back()->withErrors([$profile => $this->profileError($profile)])->withInput($this->safeOld($r));
        }

        return $this->runVerification($r, $s, $profile, $v);
    }

    // Verification retry after a pending/failed check. Raw BVN is required
    // again because it is never stored.
    public function retry(Request $r)
    {
        $s = $this->store($r);
        if (($s->verification_status ?? '') === 'verified') {
            return redirect()->route('onboarding')->with('message', 'This store is already verified.');
        }
        if (! $s->address || Shipping::merchantState($s) === null) {
            return redirect()->route('onboarding')->withErrors(['verification' => 'Complete your store address and delivery details first.'])->withInput($this->safeOld($r));
        }
        $this->normalizeBusinessInput($r);
        $validator = Validator::make($r->all(), $this->verificationRules($r->input('business_type')), $this->messages());
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($this->safeOld($r));
        }

        return $this->runVerification($r, $s, [], $validator->validated());
    }

    private function saveProfile(Request $r, object $s)
    {
        $validator = Validator::make($r->all(), $this->profileRules(), $this->messages());
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($this->safeOld($r));
        }
        $v = $validator->validated();
        $profile = $this->profileFromInput($v);
        if (is_string($profile)) {
            return back()->withErrors([$profile => $this->profileError($profile)])->withInput($this->safeOld($r));
        }
        $profile['updated_at'] = now();
        DB::table('stores')->where('id', $s->id)->update($profile);
        $this->audit($r, 'store.onboarding_profile', $s->id);

        return back()->with('message', 'Store setup saved. Your address, delivery regions and storefront colour are updated.');
    }

    private function profileError(string $key): string
    {
        return match ($key) {
            'state' => 'Choose your state from the list.',
            'ship_states' => 'Choose ship-to states from the list.',
            default => 'Choose a valid storefront colour (for example #0f5a43).',
        };
    }

    private function profileRules(): array
    {
        return [
            'address' => ['required', 'string', 'min:10', 'max:500'],
            'state' => ['required', 'string', 'max:60'],
            'ship_states' => ['nullable', 'array'],
            'ship_states.*' => ['string', 'max:60'],
            'storefront_color' => ['required', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
        ];
    }

    private function verificationRules(?string $businessType): array
    {
        $rules = [
            'business_type' => ['required', Rule::in(['registered', 'individual'])],
            'consent' => ['accepted'],
        ];
        if ($businessType === 'registered') {
            $rules['business_name'] = ['nullable', 'string', 'max:150'];
            $rules['cac_number'] = ['required', 'string', 'max:20', 'regex:/^(RC|BN|IT)\d{3,12}$/'];
        } elseif ($businessType === 'individual') {
            $rules['first_name'] = ['required', 'string', 'max:80'];
            $rules['last_name'] = ['required', 'string', 'max:80'];
            $rules['bvn'] = ['required', 'digits:11'];
            $rules['date_of_birth'] = ['required', 'date_format:Y-m-d', 'before:today'];
        }

        return $rules;
    }

    private function messages(): array
    {
        return [
            'address.required' => 'Enter the store\'s full address.',
            'address.min' => 'Enter a complete store address (at least 10 characters).',
            'storefront_color.regex' => 'Choose a valid storefront colour (for example #0f5a43).',
            'business_type.required' => 'Choose Registered business (CAC) or Individual (BVN).',
            'business_type.in' => 'Choose Registered business (CAC) or Individual (BVN).',
            'cac_number.required' => 'Enter the CAC registration number.',
            'cac_number.regex' => 'Enter a valid CAC number, for example RC123456 or BN123456.',
            'bvn.required' => 'Enter the 11-digit BVN.',
            'bvn.digits' => 'Enter a valid 11-digit BVN.',
            'date_of_birth.before' => 'Enter a valid date of birth in the past.',
            'consent.accepted' => 'Confirm that you have consent to verify these details.',
        ];
    }

    // Strip decoration from CAC numbers before validation; never log or flash a BVN.
    private function normalizeBusinessInput(Request $r): void
    {
        if ($r->input('business_type') === 'registered') {
            $r->merge(['cac_number' => Verification::normalizeCac((string) $r->input('cac_number', ''))]);
        }
    }

    // Returns the profile update array, or an error key string.
    private function profileFromInput(array $v): array|string
    {
        $state = Shipping::normalize((string) $v['state']);
        if ($state === null) {
            return 'state';
        }
        $ship = [];
        foreach ((array) ($v['ship_states'] ?? []) as $raw) {
            $normalized = Shipping::normalize((string) $raw);
            if ($normalized === null) {
                return 'ship_states';
            }
            if ($normalized !== $state) {
                $ship[] = $normalized;
            }
        }
        $ship = array_values(array_unique($ship));
        sort($ship);
        $color = StorefrontTheme::normalize((string) $v['storefront_color']);
        if ($color === null) {
            return 'storefront_color';
        }

        return [
            'address' => trim((string) $v['address']),
            'state' => $state,
            'ship_states' => json_encode($ship, JSON_THROW_ON_ERROR),
            'storefront_color' => $color,
        ];
    }

    private function runVerification(Request $r, object $s, array $profile, array $v): RedirectResponse
    {
        $type = $v['business_type'] === 'registered' ? 'registered' : 'individual';
        if ($type === 'registered') {
            $cac = (string) $v['cac_number'];
            $business = [
                'business_type' => 'registered',
                'verification_type' => 'kyb',
                'business_name' => trim((string) ($v['business_name'] ?? '')) ?: null,
                'business_registration_number' => $cac,
            ];
            $input = ['cac_number' => $cac, 'business_name' => $business['business_name']];
        } else {
            $business = [
                'business_type' => 'individual',
                'verification_type' => 'kyc',
                'business_name' => null,
                'business_registration_number' => null,
            ];
            $input = [
                'bvn' => (string) $v['bvn'],
                'first_name' => trim((string) $v['first_name']),
                'last_name' => trim((string) $v['last_name']),
                'date_of_birth' => (string) $v['date_of_birth'],
            ];
        }

        $outcome = Verification::run($type, $input);
        $update = array_merge($profile, $business, [
            'verification_status' => $outcome['status'],
            'verification_message' => $outcome['message'],
            'verification_reference' => $outcome['reference'],
            'verification_checked_at' => now(),
            'verification_name' => $outcome['name'],
            'verification_id_masked' => $outcome['id_masked'],
            'updated_at' => now(),
        ]);
        if ($outcome['status'] !== 'failed') {
            $update['onboarded_at'] = $s->onboarded_at ?: now();
        }
        DB::table('stores')->where('id', $s->id)->update($update);
        $this->audit($r, 'store.verification_'.$outcome['status'], $s->id, $business['verification_type'].':'.($outcome['id_masked'] ?? ''));

        if ($outcome['status'] === 'verified') {
            $label = $type === 'registered' ? 'CAC business verification (KYB)' : 'BVN identity verification (KYC)';

            return redirect('/merchant')->with('message', 'Store setup complete. Your '.$label.' was successful.');
        }
        if ($outcome['status'] === 'pending') {
            return redirect('/merchant')->with('message', 'Store setup saved. '.$outcome['message'].' You can activate your store and start selling now — the Verified badge appears once the platform team finishes review. Payouts are reviewed before settlement regardless.');
        }

        // Failed: keep the merchant on the onboarding form to correct and retry.
        if ($s->onboarded_at !== null) {
            return redirect()->route('onboarding')->withErrors(['verification' => 'Verification failed: '.$outcome['message']])->withInput($this->safeOld($r));
        }

        return back()->withErrors(['verification' => 'Verification failed: '.$outcome['message']])->withInput($this->safeOld($r));
    }

    // Request fields safe to flash back to the form (never the BVN).
    private function safeOld(Request $r): array
    {
        $only = $r->only([
            'address', 'state', 'ship_states', 'storefront_color', 'business_type',
            'business_name', 'cac_number', 'first_name', 'last_name', 'date_of_birth',
        ]);
        foreach ($only as $key => $value) {
            if ($key === 'ship_states') {
                $only[$key] = is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
            } elseif (! is_scalar($value) && $value !== null) {
                unset($only[$key]);
            }
        }

        return $only;
    }
}
