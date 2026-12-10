<?php
namespace App\Http\Controllers;
use App\Services\Paystack;
use App\Services\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class WebhookController extends Controller {
 private function record(string $kind,?int $store,string $raw){$data=json_decode($raw,true);abort_unless(is_array($data),400);DB::table('webhook_events')->insertOrIgnore(['store_id'=>$store,'kind'=>$kind,'dedupe'=>hash('sha256',$kind.':'.$store.':'.$raw),'payload'=>$raw,'created_at'=>now(),'updated_at'=>now()]);return response('ok');}
 public function verifyMeta(Request $r){$verify=config('services.meta.verify_token');abort_unless($verify && $r->query('hub_mode')==='subscribe' && hash_equals($verify,(string)$r->query('hub_verify_token')),403);return response((string)$r->query('hub_challenge'),200)->header('Content-Type','text/plain');}
 public function meta(Request $r){$raw=$r->getContent();abort_if(strlen($raw)>1048576,413);$secret=config('services.meta.app_secret');$sig=(string)$r->header('X-Hub-Signature-256');abort_unless($secret&&hash_equals('sha256='.hash_hmac('sha256',$raw,$secret),$sig),403);return $this->record('meta',null,$raw);}
 public function platform(Request $r){$raw=$r->getContent();abort_if(strlen($raw)>1048576,413);$key=config('services.paystack.platform_key');abort_unless($key&&str_starts_with($key,'sk_live_')&&Paystack::valid($raw,$r->header('Paystack-Signature'),$r->header('x-paystack-signature'),config('services.paystack.platform_webhook_secret'),$key),403);return $this->record('platform',null,$raw);}
 public function media(string $path){abort_unless(str_starts_with($path,'products/')&&!str_contains($path,'..'),404);$disk=Storage::disk('public');abort_unless($disk->exists($path),404);return response()->file($disk->path($path),['Cache-Control'=>'public, max-age=86400','X-Content-Type-Options'=>'nosniff']);}
 public function download(string $token){try{$encoded=strtr($token,'-_','+/');$encoded.=str_repeat('=',(4-strlen($encoded)%4)%4);$grant=json_decode(Crypt::decryptString($encoded),true,flags:JSON_THROW_ON_ERROR);}catch(\Throwable){abort(404);}abort_unless(is_array($grant)&&isset($grant['store'],$grant['order'],$grant['product'],$grant['expires'])&&is_int($grant['expires'])&&$grant['expires']>time(),404);$order=DB::table('store_orders')->where('id',$grant['order'])->where('store_id',$grant['store'])->where('payment_status','paid')->first();abort_unless($order,404);$items=json_decode($order->items,true)?:[];$item=collect($items)->first(fn($x)=>($x['id']??null)===$grant['product']&&($x['type']??null)==='digital');$path=$item['file_path']??'';abort_unless($path&&str_starts_with($path,'digital/'.$grant['store'].'/')&&Storage::disk('local')->exists($path),404);return Storage::disk('local')->download($path,basename($path),['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer']);}
 public function checkoutReturn(Request $r){
  $ref=mb_substr((string)$r->query('reference',$r->query('trxref','')),0,64);
  $order=$ref!==''?DB::table('store_orders')->where('reference',$ref)->first():null;
  abort_unless($order,404);
  if($order->payment_status!=='paid'){
   try{
    $key=Paystack::key(config('services.paystack.platform_key'));
    $tx=Paystack::request($key,'GET','/transaction/verify/'.rawurlencode($order->reference));
    if(($tx['status']??'')==='success'){(new Worker)->confirmOrder($order,$tx);$order=DB::table('store_orders')->where('id',$order->id)->first();}
   }catch(\Throwable $e){logger()->info('checkout_return_verify_failed',['reference'=>$order->reference,'error'=>get_class($e),'detail'=>mb_substr($e->getMessage(),0,200)]);}
  }
  $store=DB::table('stores')->where('id',$order->store_id)->first();
  abort_unless($store,404);
  $number=$this->whatsappNumber($store);
  $text='Hello, I have paid for order '.$order->reference.'. Please track my order.';
  $wa=$number!==''?'https://wa.me/'.$number.'?text='.rawurlencode($text):null;
  return view('checkout-return',['order'=>$order,'store'=>$store,'paid'=>$order->payment_status==='paid','wa'=>$wa]);
 }
 private function whatsappNumber(object $store): string {
  $digits='';
  try{
   if(!empty($store->phone_number_id)&&!empty($store->whatsapp_token)){
    $version=config('services.meta.version');
    if(preg_match('/^v\d+\.\d+$/',$version)){
     $token=Crypt::decryptString($store->whatsapp_token);
     $res=Http::withToken($token)->timeout(6)->get('https://graph.facebook.com/'.$version.'/'.$store->phone_number_id,['fields'=>'display_phone_number']);
     $n=$res->json('display_phone_number');
     if(is_string($n))$digits=preg_replace('/\D+/','',$n);
    }
   }
  }catch(\Throwable $e){}
  if($digits===''){
   $owner=DB::table('users')->where('store_id',$store->id)->where('role','merchant')->orderBy('id')->first();
   if($owner&&$owner->phone)$digits=preg_replace('/\D+/','',(string)$owner->phone);
  }
  if($digits!==''&&str_starts_with($digits,'0')){
   $cc=['NGN'=>'234','GHS'=>'233','ZAR'=>'27','KES'=>'254'][strtoupper((string)$store->currency)]??'';
   if($cc!=='')$digits=$cc.substr($digits,1);
  }
  return $digits;
 }
}
