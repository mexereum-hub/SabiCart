<?php
namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Resolve the number a shopper should message: the store's own WhatsApp display number
// read from Meta when possible, otherwise the owner's phone, with a leading 0 expanded
// to the country code implied by the store currency.
class StoreContact {
 public static function whatsapp(object $store): string {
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
