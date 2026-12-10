<?php

use App\Services\RenewalReminder;
use App\Services\Worker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

Artisan::command('store:work',function(){ $lock=Cache::lock('store-work',180);if(!$lock->get()){ $this->warn('Worker already running.');return 0;}try{(new Worker)->run();}finally{$lock->release();}return 0;})->purpose('Process webhooks, checkout and outbound messages');
Artisan::command('platform:admin',function(){if(DB::table('users')->where('role','superadmin')->exists()){$this->error('A super administrator already exists.');return 1;}$name=$this->ask('Administrator name');$email=strtolower((string)$this->ask('Administrator email'));$pass=$this->secret('Administrator password (minimum 12 characters)');if(!$name||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen((string)$pass)<12||strlen((string)$pass)>128){$this->error('Invalid name, email, or password.');return 1;}DB::table('users')->insert(['name'=>$name,'email'=>$email,'password'=>Hash::make($pass),'role'=>'superadmin','enabled'=>true,'created_at'=>now(),'updated_at'=>now()]);$this->info('Administrator created.');return 0;})->purpose('Create the first administrator interactively');
Artisan::command('platform:sample-products {store}',function(string $store){if(!ctype_digit($store)||!DB::table('stores')->where('id',(int)$store)->exists()){$this->error('Store ID not found.');return 1;}if(DB::table('products')->where('store_id',(int)$store)->exists()){$this->error('Store already has products; no samples added.');return 1;}$path='digital/'.$store.'/sample-guide.txt';\Illuminate\Support\Facades\Storage::disk('local')->put($path,"SAMPLE DIGITAL PRODUCT\nReplace with a product you have rights to sell.\n");foreach([['name'=>'Sample guide','type'=>'digital','price'=>100000,'stock'=>null,'file_path'=>$path],['name'=>'Sample mug','type'=>'physical','price'=>250000,'stock'=>10,'file_path'=>null]] as $p)DB::table('products')->insert($p+['store_id'=>(int)$store,'created_at'=>now(),'updated_at'=>now()]);$this->info('Two sample products added. Prices are illustrative subunits.');return 0;})->purpose('Add sample products to an empty store');
Artisan::command('store:renewal-reminders',function(){ $n=(new RenewalReminder)->run();$this->info($n.' renewal reminder(s) sent.');return 0;})->purpose('Email merchants about upcoming subscription renewals');
Artisan::command('store:reconcile-orders {--store=} {--limit=100} {--dry-run}',function(){ $store=$this->option('store');if($store!==null&&!ctype_digit((string)$store)){$this->error('--store must be a numeric store id.');return 1;}$limit=(int)$this->option('limit');if($limit<1||$limit>1000){$this->error('--limit must be between 1 and 1000.');return 1;}try{$r=(new Worker)->reconcilePendingOrders($limit,$store!==null?(int)$store:null,(bool)$this->option('dry-run'));}catch(\Throwable $e){$this->error($e->getMessage());return 1;}$this->info('Checked '.$r['checked'].' pending order(s): '.$r['paid'].' marked paid, '.$r['pending'].' still unpaid, '.$r['failed'].' error(s).');foreach($r['errors'] as $err)$this->warn($err);return $r['failed']>0?1:0;})->purpose('Verify pending store orders against Paystack and mark paid ones paid');
Schedule::command('store:work')->everyMinute()->withoutOverlapping(4);
Schedule::command('store:reconcile-orders')->hourly()->withoutOverlapping(10);
Schedule::command('store:renewal-reminders')->dailyAt('08:00');
