<?php

namespace App\Actions\Fortify;

use App\Mail\KycDocuments\AdminKycReceived;
use App\Mail\Users\AdminUserRegistered;
use App\Models\Currency\Currency;
use App\Models\User\User;
use App\Models\Wallet\Wallet;
use Carbon\Carbon;
use Database\Seeders\Roles\RolesSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Jetstream\Jetstream;
use Setting;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array  $input
     * @return \App\Models\User
     */
    public function create(array $input)
    {
        if(config('app.readonly')) {
            $rules = [
                'email' => 'required',
            ];
            $customMessages = [
                'required' => "In Demo Version we enabled READ ONLY mode to protect our demo content."
            ];

            Validator::make($input, $rules, $customMessages)->validate();
        };

        $status = setting('recaptcha.status', false);

        $site_key = config('captcha.sitekey');
        $site_secret = config('captcha.secret');

        // Determine registration method (email or phone)
        $registerByPhone = !empty($input['phone']) && empty($input['email']);

        $validationRules = [
            'email' => $registerByPhone
                ? ['nullable', 'string', 'email', 'max:255']
                : ['required', 'string', 'email', 'max:255', 'unique:users'],
            /*'phone' => $registerByPhone
                ? ['required', 'string', 'regex:/^\+[1-9]\d{1,14}$/', 'max:20', 'unique:users']
                : ['nullable', 'string', 'regex:/^\+[1-9]\d{1,14}$/', 'max:20'],*/
            'password' => $this->passwordRules(),
            'terms' => ['required', 'accepted']
        ];

        if($status && $site_key && $site_secret) {
            $validationRules['g-recaptcha-response'] = ['required', 'captcha'];
        }

        if(isset($input['email'])) {
            $input['email'] = mb_strtolower($input['email']);
        }

        $requireReferral = Setting::get('general.registration_referral_required', false);

        if ($requireReferral) {
            $validationRules['referral'] = ['required', 'exists:users,referral_code'];
        }

        $customMessages = [
            'email.required' => 'The email field is required when registering with email.',
            'email.unique' => 'This email is already registered.',
            'phone.required' => 'The phone number field is required when registering with phone.',
            'phone.regex' => 'Please enter a valid phone number with country code (e.g., +1234567890).',
            'phone.unique' => 'This phone number is already registered.',
            'phone.max' => 'Phone number must not exceed 20 characters.',
        ];

        Validator::make($input, $validationRules, $customMessages)->validate();

        $referral_code = request()->get('referral', null);
        $referral = null;

        if($referral_code) {
            $referral = User::authorizable()->where('referral_code', $referral_code)->first();
        }

        $firstUser = User::first();

        // Set name based on registration method
        $name = $registerByPhone ? ($input['phone'] ?? '') : ($input['email'] ?? '');

        $user = User::create([
            'name' => $name,
            'email' => $input['email'] ?? null,
            //'phone' => $input['phone'] ?? null,
            'password' => Hash::make($input['password']),
            'referral_code' => $this->getUniqueReferralCode(),
            'referral_id' => $referral ? $referral->id : null,
        ]);

        $user->assignRole('user');

        if(config('app.readonly')) {

            $user->email_verified_at = Carbon::now();
            $user->kyc_verified_at = Carbon::now();
            $user->update();

            $currencyUSDT = Currency::where('symbol', 'USDT')->first();
            $currencyBTC = Currency::where('symbol', 'BTC')->first();

            if($currencyUSDT) {
                $wallet = Wallet::where('user_id', $user->id)->where('currency_id', $currencyUSDT->id)->first();
                if($wallet) {
                    $wallet->balance_in_wallet = 100;
                    $wallet->update();
                }

                $wallet = Wallet::where('user_id', $user->id)->where('currency_id', $currencyBTC->id)->first();
                if($wallet) {
                    $wallet->balance_in_wallet = 0.01;
                    $wallet->update();
                }


            }

        }

        if(!$firstUser) {

            $roles = array_column(RolesSeeder::ROLES, 'name');

            foreach ($roles as $role) {
                $user->assignRole($role);
            }

            $user->email_verified_at = Carbon::now();
            $user->kyc_verified_at = Carbon::now();
            $user->update();

            return $user;
        }

        // Admin Email Notification
        $adminEmail = Setting::get('notification.admin_email', false);
        $notificationAllowed = Setting::get('notification.new_user_registered', false);

        if($adminEmail && $notificationAllowed) {
            $route = route('admin.users') . "?search=" . $input['email'];
            Mail::to($adminEmail)->queue(new AdminUserRegistered($input['email'], $route));
        }
        // END Admin Email Notification

        return $user;

    }

    public function getUniqueReferralCode() {

        $str = generate_string();

        if(User::where('referral_code', $str)->exists()) {
            return $this->getUniqueReferralCode();
        }

        return $str;
    }
}
