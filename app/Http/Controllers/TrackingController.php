<?php
namespace App\Http\Controllers;

use App\Services\OrderItems;
use App\Services\StoreContact;
use App\Services\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Public order lookup for shoppers. Orders are addressed by an unguessable reference
// (ord + 30 random characters), so no login is needed and nothing is enumerable.
class TrackingController extends Controller {
 public function show(Request $r){
  $input=mb_substr(trim((string)$r->query('reference','')),0,120);
  $order=null;$store=null;$items=[];$note=null;$wa=null;
  if($input!==''){
   $ref=preg_match('/ord[a-z0-9]{30}/i',$input,$m)?mb_strtolower($m[0]):null;
   if($ref===null){
    $note='That does not look like an order number. It starts with ORD and is 33 characters long.';
   }else{
    $order=DB::table('store_orders')->where('reference',$ref)->first();
    if(!$order)$note='We could not find that order. Check the number on your payment receipt and try again.';
   }
  }
  if($order){
   $order=(new Worker)->refreshOrder($order);
   $store=DB::table('stores')->where('id',$order->store_id)->first();
   if(!$store){$order=null;$note='We could not find that order.';}
   else{
    $items=OrderItems::for($order);
    $number=StoreContact::whatsapp($store);
    if($number!=='')$wa='https://wa.me/'.$number.'?text='.rawurlencode('Hello, I would like an update on order '.$order->reference.'.');
   }
  }
  return view('track',['reference'=>$input,'order'=>$order,'store'=>$store,'items'=>$items,'wa'=>$wa,'note'=>$note]);
 }
}
