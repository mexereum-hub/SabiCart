<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EnvFile;
use App\Services\Paystack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SetupController extends Controller
{
    private function guard(): void
    {
        abort_if(DB::table('users')->where('role', 'superadmin')->exists(), 404);
    }

    private function reachable(): void
    {
        try {
            $this->guard();
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            abort(response('SabiCart is not ready yet: it cannot reach the database. In cPanel File Manager open .env and check DB_DATABASE, DB_USERNAME and DB_PASSWORD, then reload this page. The database tables are created automatically - no terminal is needed.', 503)->header('Content-Type', 'text/plain; charset=utf-8'));
        }
    }

    public function form()
    {
        $this->reachable();

        return view('setup', ['paystack_url' => url('/webhooks/platform'), 'whatsapp_url' => url('/webhooks/whatsapp')]);
    }

    public function save(Request $r, EnvFile $env)
    {
        $this->reachable();
        $v = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:190|unique:users,email', 'password' => 'required|string|min:12|max:128|confirmed', 'paystack_key' => 'nullable|string|max:255', 'paystack_webhook_secret' => 'nullable|string|max:255', 'meta_app_secret' => 'nullable|string|max:255', 'meta_verify_token' => 'nullable|string|max:255', 'meta_version' => 'nullable|string|max:20']);
        $key = trim((string) ($v['paystack_key'] ?? ''));
        if ($key !== '' && ! Paystack::keyAllowed($key)) {
            return back()->withErrors(['paystack_key' => 'A Paystack LIVE secret key must start with sk_live_ (sk_test_ keys only work when APP_ENV=local).'])->withInput();
        }
        $map = ['paystack_key' => 'PAYSTACK_PLATFORM_SECRET_KEY', 'paystack_webhook_secret' => 'PAYSTACK_PLATFORM_WEBHOOK_SECRET', 'meta_app_secret' => 'META_APP_SECRET', 'meta_verify_token' => 'META_VERIFY_TOKEN', 'meta_version' => 'META_API_VERSION'];
        $settings = [];
        foreach ($map as $field => $envKey) {
            $value = trim((string) ($v[$field] ?? ''));
            if ($value !== '') {
                $settings[$envKey] = $value;
            }
        }
        try {
            $env->set($settings);
        } catch (RuntimeException $e) {
            return back()->withErrors(['setup' => 'Could not write the .env file ('.$e->getMessage().'). No settings were saved and no administrator was created. Fix the file permissions and try again, or create the administrator with php artisan platform:admin.'])->withInput();
        }
        Artisan::call('config:clear');
        $id = DB::table('users')->insertGetId(['name' => $v['name'], 'email' => strtolower($v['email']), 'password' => Hash::make($v['password']), 'role' => 'superadmin', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        Auth::login(User::find($id));

        return redirect('/admin')->with('message', 'Setup complete. The administrator account is ready and the connection details were saved.');
    }
}
