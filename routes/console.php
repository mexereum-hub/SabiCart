<?php

use App\Services\DigitalFileRetention;
use App\Services\Health;
use App\Services\Paystack;
use App\Services\RenewalReminder;
use App\Services\Worker;
use App\Jobs\RunStoreWorker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('store:work', function () {
    try {
        if (RunStoreWorker::dispatchIfConfigured()) {
            $this->info('Worker queue dispatch requested.');

            return 0;
        }
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    $lock = Cache::lock('store-work', 180);
    if (! $lock->get()) {
        $this->warn('Worker already running.');

        return 0;
    } try {
        (new Worker)->run();
        Cache::put('worker:last_run', now()->toIso8601String());
    } finally {
        $lock->release();
    }

    return 0;
})->purpose('Process webhooks, checkout and outbound messages');
Artisan::command('store:prune-digital-files {--dry-run}', function (DigitalFileRetention $files) {
    try {
        $result = $files->prune((bool) $this->option('dry-run'));
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }

    $action = $this->option('dry-run') ? 'would delete' : 'deleted';
    $this->info($result['scanned'].' file(s) scanned; '.$result['deleted'].' '.$action.', '.$result['retained'].' retained.');

    return 0;
})->purpose('Remove digital files not used by current products or active orders');
Artisan::command('platform:admin', function () {
    if (DB::table('users')->where('role', 'superadmin')->exists()) {
        $this->error('A super administrator already exists.');

        return 1;
    }$name = $this->ask('Administrator name');
    $email = strtolower((string) $this->ask('Administrator email'));
    $pass = $this->secret('Administrator password (minimum 12 characters)');
    if (! $name || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $pass) < 12 || strlen((string) $pass) > 128) {
        $this->error('Invalid name, email, or password.');

        return 1;
    }DB::table('users')->insert(['name' => $name, 'email' => $email, 'password' => Hash::make($pass), 'role' => 'superadmin', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->info('Administrator created.');

    return 0;
})->purpose('Create the first administrator interactively');
Artisan::command('platform:sample-products {store}', function (string $store) {
    if (! ctype_digit($store) || ! DB::table('stores')->where('id', (int) $store)->exists()) {
        $this->error('Store ID not found.');

        return 1;
    }if (DB::table('products')->where('store_id', (int) $store)->exists()) {
        $this->error('Store already has products; no samples added.');

        return 1;
    }$path = 'digital/'.$store.'/sample-guide.txt';
    Storage::disk('local')->put($path, "SAMPLE DIGITAL PRODUCT\nReplace with a product you have rights to sell.\n");
    foreach ([['name' => 'Sample guide', 'type' => 'digital', 'price' => 100000, 'stock' => null, 'file_path' => $path], ['name' => 'Sample mug', 'type' => 'physical', 'price' => 250000, 'stock' => 10, 'file_path' => null]] as $p) {
        DB::table('products')->insert($p + ['store_id' => (int) $store, 'created_at' => now(), 'updated_at' => now()]);
    }$this->info('Two sample products added. Prices are illustrative subunits.');

    return 0;
})->purpose('Add sample products to an empty store');
Artisan::command('platform:mfa-reset {email}', function (string $email) {
    $u = DB::table('users')->where('email', strtolower(trim($email)))->first();
    if (! $u) {
        $this->error('User not found.');

        return 1;
    }DB::table('users')->where('id', $u->id)->update(['mfa_secret' => null, 'mfa_enabled_at' => null, 'mfa_last_step' => null, 'mfa_backup_codes' => null, 'updated_at' => now()]);
    $this->info('Two-factor authentication cleared for '.$u->email.'.');

    return 0;
})->purpose('Clear MFA for a locked-out account (last resort)');
Artisan::command('platform:billing-probe {--subscription=} {--reference=} {--events=10}', function () {
    try {
        $key = Paystack::key(config('services.paystack.platform_key'));
    } catch (Throwable $e) {
        $this->error('No usable Paystack key: '.$e->getMessage());

        return 1;
    }$this->info('Paystack key accepted (live mode).');
    try {
        $plans = Paystack::request($key, 'GET', '/plan?perPage=3');
        $this->info('API reachable — '.count($plans['data'] ?? []).' plan(s) on page 1.');
    } catch (Throwable $e) {
        $this->warn('Plan listing failed: '.mb_substr($e->getMessage(), 0, 200));
    }
    if ($code = $this->option('subscription')) {
        try {
            $s = Paystack::request($key, 'GET', '/subscription/'.rawurlencode($code));
            $this->newLine();
            $this->info('Subscription '.$code.':');
            $this->line('  status: '.($s['status'] ?? '?').' | domain: '.($s['domain'] ?? '?').' | next_payment: '.($s['next_payment_date'] ?? '—'));
            $this->line('  customer_code: '.($s['customer']['customer_code'] ?? 'MISSING').' | plan_code: '.($s['plan']['plan_code'] ?? 'MISSING'));
            $this->line('  email_token present: '.(! empty($s['email_token']) ? 'yes' : 'NO — cancel() will fail').' | subscription_code: '.($s['subscription_code'] ?? '—'));
        } catch (Throwable $e) {
            $this->error('Subscription lookup failed: '.mb_substr($e->getMessage(), 0, 200));

            return 1;
        }
    }
    if ($ref = $this->option('reference')) {
        try {
            $tx = Paystack::request($key, 'GET', '/transaction/verify/'.rawurlencode($ref));
            $this->newLine();
            $this->info('Transaction '.$ref.':');
            $this->line('  status: '.($tx['status'] ?? '?').' | domain: '.($tx['domain'] ?? '?').' | amount: '.($tx['amount'] ?? '?').' '.($tx['currency'] ?? ''));
            $this->line('  plan.plan_code: '.($tx['plan']['plan_code'] ?? 'ABSENT').' | plan_object.plan_code: '.($tx['plan_object']['plan_code'] ?? 'ABSENT').' | subscription: '.($tx['subscription']['subscription_code'] ?? 'none'));
            $this->line('  customer_code: '.($tx['customer']['customer_code'] ?? 'MISSING'));
        } catch (Throwable $e) {
            $this->error('Verify failed: '.mb_substr($e->getMessage(), 0, 200));

            return 1;
        }
    }
    $n = max(1, min(50, (int) $this->option('events')));
    $rows = DB::table('webhook_events')->where('kind', 'platform')->orderByDesc('id')->limit($n)->get(['id', 'status', 'attempts', 'updated_at']);
    $this->newLine();
    $this->info('Last '.$rows->count().' platform webhook event(s):');
    foreach ($rows as $e) {
        $this->line('  #'.$e->id.' '.$e->status.' (attempts '.$e->attempts.') '.$e->updated_at);
    }

    return 0;
})->purpose('Probe Paystack billing: key, subscription, transaction verify, recent webhook events');
Artisan::command('store:cart-recovery', function () {
    $nudged = 0;
    $cleared = 0;
    $rows = DB::table('conversations')->join('stores', 'stores.id', '=', 'conversations.store_id')->where('stores.status', 'active')->where('conversations.last_message_at', '<', now()->subHours(2))->where('conversations.last_message_at', '>', now()->subHours(23))->get(['conversations.*', 'stores.name as store_name']);
    foreach ($rows as $c) {
        $state = json_decode($c->state, true) ?: [];
        $cart = $state['cart'] ?? [];
        if (! is_array($cart) || $cart === [] || ($state['nudge_hash'] ?? null) === md5(json_encode($cart))) {
            continue;
        }
        DB::transaction(function () use ($c, $cart, &$nudged) {
            $cur = DB::table('conversations')->where('id', $c->id)->lockForUpdate()->first();
            if (! $cur) {
                return;
            }
            $st = json_decode($cur->state, true) ?: [];
            $cart = $st['cart'] ?? [];
            if (! is_array($cart) || $cart === []) {
                return;
            }
            $hash = md5(json_encode($cart));
            if (($st['nudge_hash'] ?? null) === $hash) {
                return;
            }
            $st['nudge_hash'] = $hash;
            DB::table('conversations')->where('id', $c->id)->update(['state' => json_encode($st, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            DB::table('outbound_messages')->insert(['store_id' => $c->store_id, 'phone' => $c->phone, 'payload' => json_encode(['type' => 'text', 'text' => ['body' => 'Hi! You left items in your cart at '.$c->store_name.'. Reply CART to review your items or CHECKOUT to finish your order.']], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
            $nudged++;
        });
    }
    $old = DB::table('conversations')->where('last_message_at', '<', now()->subHours(48))->get();
    foreach ($old as $c) {
        DB::transaction(function () use ($c, &$cleared) {
            $cur = DB::table('conversations')->where('id', $c->id)->lockForUpdate()->first();
            if (! $cur) {
                return;
            }
            $st = json_decode($cur->state, true) ?: [];
            $cart = $st['cart'] ?? [];
            if (! is_array($cart) || $cart === []) {
                return;
            }
            $st['cart'] = [];
            $st['step'] = 'browse';
            unset($st['method'],$st['email'],$st['address'],$st['nudge_hash']);
            DB::table('conversations')->where('id', $c->id)->update(['state' => json_encode($st, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            $cleared++;
        });
    }
    $this->info($nudged.' cart nudge(s) queued, '.$cleared.' stale cart(s) cleared.');

    return 0;
})->purpose('Nudge customers with abandoned carts inside the messaging window and clear stale carts');
Artisan::command('store:renewal-reminders', function () {
    $n = (new RenewalReminder)->run();
    $this->info($n.' renewal reminder(s) sent.');

    return 0;
})->purpose('Email merchants about upcoming subscription renewals');
Artisan::command('store:reconcile-orders {--store=} {--limit=100} {--dry-run}', function () {
    $store = $this->option('store');
    if ($store !== null && ! ctype_digit((string) $store)) {
        $this->error('--store must be a numeric store id.');

        return 1;
    }$limit = (int) $this->option('limit');
    if ($limit < 1 || $limit > 1000) {
        $this->error('--limit must be between 1 and 1000.');

        return 1;
    }try {
        $r = (new Worker)->reconcilePendingOrders($limit, $store !== null ? (int) $store : null, (bool) $this->option('dry-run'));
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }$this->info('Checked '.$r['checked'].' pending order(s): '.$r['paid'].' marked paid, '.$r['pending'].' still unpaid, '.$r['failed'].' error(s).');
    foreach ($r['errors'] as $err) {
        $this->warn($err);
    }

    return $r['failed'] > 0 ? 1 : 0;
})->purpose('Verify pending store orders against Paystack and mark paid ones paid');
Artisan::command('platform:digest', function () {
    $h = Health::snapshot();
    $issues = Health::issues($h);
    if (! $issues) {
        $this->info('All clear — no digest sent.');

        return 0;
    }
    $admins = DB::table('users')->where('role', 'superadmin')->where('enabled', 1)->get(['name', 'email']);
    if (! $admins->count()) {
        $this->warn('Issues found but no enabled superadmin to email.');

        return 1;
    }
    $body = 'SabiCart daily digest — '.count($issues)." item(s) need attention:\n\n".implode("\n", array_map(fn ($i) => '• '.$i, $issues))."\n\nLive dashboard: ".url('/admin/health')."\n— SabiCart";
    $sent = 0;
    foreach ($admins as $a) {
        try {
            Mail::raw($body, fn ($m) => $m->to($a->email)->subject('SabiCart digest: '.count($issues).' item(s) need attention'));
            $sent++;
        } catch (Throwable $e) {
            $this->warn('Digest email to '.$a->email.' failed: '.mb_substr($e->getMessage(), 0, 200));
        }
    }
    $this->info('Digest sent to '.$sent.'/'.$admins->count().' admin(s).');

    return 0;
})->purpose('Email superadmins a daily ops digest when queues or failures need attention');
Schedule::command('platform:digest')->dailyAt('07:00');
Schedule::command('store:work')->everyMinute()->withoutOverlapping(4);
Schedule::command('store:reconcile-orders')->hourly()->withoutOverlapping(10);
Schedule::command('store:renewal-reminders')->dailyAt('08:00');
Schedule::command('store:cart-recovery')->everyThirtyMinutes();
Schedule::command('store:prune-digital-files')->dailyAt('03:00')->withoutOverlapping();
