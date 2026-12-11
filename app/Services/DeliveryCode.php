<?php
namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

// Proof of delivery: the shopper receives a 6-digit code with their paid receipt and gives it
// to the merchant on handover. The merchant cannot mark the order fulfilled without it.
// Stored encrypted so STATUS can resend it; never shown in the merchant or admin workspace.
class DeliveryCode {
 public static function for(object $order): string {
  if(!empty($order->delivery_code))return Crypt::decryptString($order->delivery_code);
  DB::table('store_orders')->where('id',$order->id)->whereNull('delivery_code')->update(['delivery_code'=>Crypt::encryptString(str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT)),'updated_at'=>now()]);
  return Crypt::decryptString((string)DB::table('store_orders')->where('id',$order->id)->value('delivery_code'));
 }

 public static function matches(object $order,string $input): bool {
  if(empty($order->delivery_code))return false;
  return hash_equals(Crypt::decryptString($order->delivery_code),$input);
 }
}
