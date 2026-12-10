<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class Commerce {
 private function send(int $store,string $phone,string $text): void {DB::table('outbound_messages')->insert(['store_id'=>$store,'phone'=>$phone,'payload'=>json_encode(['type'=>'text','text'=>['body'=>$text]],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);}
 private function image(object $p): ?string {return $p->image_path?url('/media/'.$p->image_path):null;}
 private function active(object $s): bool {return $s->status==='active'&&DB::table('subscriptions')->where('store_id',$s->id)->where('status','active')->where('paid_until','>',now())->exists();}
 private function amount(int $n,string $currency): string{return $currency.' '.number_format($n/100,2);}
 private function receipt(object $o): string {$lines=['Payment verified for order '.$o->reference.'.'];foreach(json_decode($o->items,true)?:[] as $item){if($item['type']==='digital'){$token=rtrim(strtr(Crypt::encryptString(json_encode(['store'=>$o->store_id,'order'=>$o->id,'product'=>$item['id'],'expires'=>time()+86400],JSON_THROW_ON_ERROR)),'+/','-_'),'=');$lines[]=$item['name'].': '.url('/download/'.urlencode($token));}}if($o->method==='delivery')$lines[]='The merchant will arrange a third-party courier.';if($o->method==='pickup'){$s=DB::table('stores')->where('id',$o->store_id)->first();$lines[]='Pickup: '.($s->pickup_instructions?:'The merchant will confirm details.');}$lines[]='Links expire after 24 hours. Send STATUS for fresh links.';return implode("\n",$lines);}
 private function pageSize(): int {$cards=((int)config('services.meta.carousel_cards'))?:3;return config('services.meta.carousel_template')&&$cards>=2&&$cards<=10?$cards-1:9;}
 private function placeholderImage(): string {return url('/branding/carousel-placeholder.png');}
 private function carouselCard(object $s,?object $p,string $payload,string $title='',string $detail=''): array {$image=$p?$this->image($p):null;if($p){$title=$p->name;$detail=$p->type.' · '.$this->amount($p->price,$s->currency);}return ['components'=>[['type'=>'header','parameters'=>[['type'=>'image','image'=>['link'=>$image?:$this->placeholderImage()]]]],['type'=>'body','parameters'=>[['type'=>'text','text'=>mb_substr($title,0,160)],['type'=>'text','text'=>mb_substr($detail,0,160)]]],['type'=>'button','sub_type'=>'quick_reply','index'=>0,'parameters'=>[['type'=>'payload','payload'=>$payload]]]]];}
 private function carousel(object $s,string $phone,int $page): bool {
  $template=(string)config('services.meta.carousel_template');$cards=((int)config('services.meta.carousel_cards'))?:3;
  if($template===''||$cards<2||$cards>10)return false;
  $size=$this->pageSize();
  $products=DB::table('products')->where('store_id',$s->id)->where('active',1)->where(fn($q)=>$q->where('type','digital')->orWhere('stock','>',0))->orderBy('id')->offset($page*$size)->limit($size+1)->get();
  if($products->isEmpty())return false;
  $built=[];foreach($products->take($size) as $p)$built[]=$this->carouselCard($s,$p,'add:'.$p->id);
  if($products->count()>$size)$built[]=$this->carouselCard($s,null,'page:'.($page+1),'More products','Tap Select to see the next items.');
  if(count($built)<$cards)$built[]=$this->carouselCard($s,null,'checkout','Checkout','Tap Select to pay for your cart.');
  if(count($built)<$cards)$built[]=$this->carouselCard($s,null,'cart','View cart','Tap Select to review the items in your cart.');
  if(count($built)!==$cards)return false;
  $cardsPayload=[];foreach($built as $i=>$card)$cardsPayload[]=['card_index'=>$i]+$card;
  DB::table('outbound_messages')->insert(['store_id'=>$s->id,'phone'=>$phone,'payload'=>json_encode(['type'=>'template','template'=>['name'=>$template,'language'=>['code'=>(string)config('services.meta.carousel_language','en_US')],'components'=>[['type'=>'carousel','cards'=>$cardsPayload]]]],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
  return true;
 }
 private function menu(object $s,string $phone,int $page): void {
  if($this->carousel($s,$phone,$page))return;
  $size=$this->pageSize();
  $products=DB::table('products')->where('store_id',$s->id)->where('active',1)->where(fn($q)=>$q->where('type','digital')->orWhere('stock','>',0))->orderBy('id')->offset($page*$size)->limit($size+1)->get();
  $rows=[];foreach($products->take($size) as $p)$rows[]=['id'=>'add:'.$p->id,'title'=>$p->name,'description'=>$p->type.' · '.$this->amount($p->price,$s->currency)];
  if($products->count()>$size)$rows[]=['id'=>'page:'.($page+1),'title'=>'More products'];
  if(!$rows){$this->send($s->id,$phone,'No products available.');return;}
  DB::table('outbound_messages')->insert(['store_id'=>$s->id,'phone'=>$phone,'payload'=>json_encode(['type'=>'interactive','interactive'=>['type'=>'list','body'=>['text'=>'Choose an item to add. Send CART or CHECKOUT.'],'action'=>['button'=>'Browse products','sections'=>[['title'=>'Products','rows'=>$rows]]]]],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);}
 public function message(object $s,array $m): void {$phone=(string)($m['from']??'');$id=(string)($m['id']??'');$input=($m['type']??'')==='text'?($m['text']['body']??null):($m['interactive']['list_reply']['id']??$m['interactive']['button_reply']['id']??null);if(!preg_match('/^\d{6,20}$/',$phone)||!$id||!is_string($input))return;
 DB::transaction(function()use($s,$phone,$id,$input){if(DB::table('message_receipts')->where('message_id',$id)->exists())return;DB::table('message_receipts')->insert(['store_id'=>$s->id,'message_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);$row=DB::table('conversations')->where('store_id',$s->id)->where('phone',$phone)->lockForUpdate()->first();$state=$row?(json_decode($row->state,true)?:[]):['cart'=>[],'step'=>'browse'];$state+=['cart'=>[],'step'=>'browse'];$raw=mb_substr(trim($input),0,500);$cmd=mb_strtolower($raw);$active=$this->active($s);
 if($cmd==='status'){$o=DB::table('store_orders')->where('store_id',$s->id)->where('phone',$phone)->where('payment_status','paid')->orderByDesc('id')->first();$pending=DB::table('store_orders')->where('store_id',$s->id)->where('phone',$phone)->where('payment_status','pending')->orderByDesc('id')->first();$this->send($s->id,$phone,$o?$this->receipt($o):($pending?'Order '.$pending->reference.' is awaiting payment verification. '.($pending->checkout_url?:'Checkout is being prepared.'):'No paid or pending orders.'));}
 elseif(!$active){$this->send($s->id,$phone,'This store is currently unavailable. Please contact the merchant.');}
 elseif(in_array($cmd,['menu','hi','hello','start'],true)){$state['step']='browse';$this->menu($s,$phone,0);}
 elseif(preg_match('/^page:(\d{1,4})$/',$cmd,$match)){$this->menu($s,$phone,(int)$match[1]);}
 elseif(preg_match('/^add:(\d+)$/',$cmd,$match)){$p=DB::table('products')->where('store_id',$s->id)->where('active',1)->where('id',$match[1])->first();if(!$p||($p->type==='physical'&&$p->stock<1))$this->send($s->id,$phone,'Item unavailable. Send MENU.');else{$state['cart'][$p->id]=min(10,($state['cart'][$p->id]??0)+1);$state['step']='browse';$caption='Added '.$p->name.'. Send MENU, CART, CLEAR or CHECKOUT.';$url=$this->image($p);if($url)$this->sendImage($s->id,$phone,$url,$caption);else $this->send($s->id,$phone,$caption);}}
 elseif($cmd==='clear'){$state=['cart'=>[],'step'=>'browse'];$this->send($s->id,$phone,'Cart cleared. Send MENU.');}
 elseif($cmd==='cart'){$lines=[];foreach($state['cart'] as $pid=>$qty){$p=DB::table('products')->where('store_id',$s->id)->where('id',$pid)->where('active',1)->first();if($p)$lines[]=$p->name.' × '.$qty.' — '.$this->amount($p->price*$qty,$s->currency);}$this->send($s->id,$phone,$lines?implode("\n",$lines):'Your cart is empty. Send MENU.');}
 elseif($cmd==='checkout'){if(!$state['cart'])$this->send($s->id,$phone,'Your cart is empty. Send MENU.');else{$physical=DB::table('products')->where('store_id',$s->id)->whereIn('id',array_keys($state['cart']))->where('type','physical')->exists();$state['method']=$physical?null:'digital';$state['step']=$physical?'method':'email';$this->send($s->id,$phone,$physical?'Reply PICKUP or DELIVERY. Delivery fee: '.$this->amount($s->delivery_fee,$s->currency).'.':'Reply with your email for Paystack checkout.');}}
 elseif($state['step']==='method'){if(in_array($cmd,['pickup','delivery'],true)){$state['method']=$cmd;$state['step']='email';$this->send($s->id,$phone,'Reply with your email for Paystack checkout.');}else $this->send($s->id,$phone,'Please reply PICKUP or DELIVERY.');}
 elseif($state['step']==='email'){if(!filter_var($raw,FILTER_VALIDATE_EMAIL)||strlen($raw)>190)$this->send($s->id,$phone,'Enter a valid email address.');else{$state['email']=$raw;if($state['method']==='delivery'){$state['step']='address';$this->send($s->id,$phone,'Reply with your full delivery address.');}else $this->createOrder($s,$phone,$state);}}
 elseif($state['step']==='address'){if(mb_strlen($raw)<8)$this->send($s->id,$phone,'Please provide a full delivery address.');else{$state['address']=$raw;$this->createOrder($s,$phone,$state);}}
 else $this->send($s->id,$phone,'Send MENU to browse, CART to review, CHECKOUT to pay, or STATUS for your order.');
 DB::table('conversations')->updateOrInsert(['store_id'=>$s->id,'phone'=>$phone],['state'=>json_encode($state,JSON_THROW_ON_ERROR),'last_message_at'=>now(),'updated_at'=>now(),'created_at'=>$row->created_at??now()]);}); }
 private function createOrder(object $s,string $phone,array &$state): void {$items=[];$total=$state['method']==='delivery'?$s->delivery_fee:0;foreach($state['cart'] as $id=>$qty){$p=DB::table('products')->where('store_id',$s->id)->where('id',$id)->where('active',1)->lockForUpdate()->first();if(!$p||$qty<1||$qty>10||($p->type==='physical'&&$p->stock<$qty)){$this->send($s->id,$phone,'An item is unavailable or has insufficient stock. Send CLEAR and try again.');$state['step']='browse';return;}$items[]=['id'=>$p->id,'name'=>$p->name,'type'=>$p->type,'price'=>$p->price,'quantity'=>$qty,'file_path'=>$p->file_path];$total+=$p->price*$qty;}
 if(!$items||$total<=0){$this->send($s->id,$phone,'Cart is empty.');return;}foreach($items as $p)if($p['type']==='physical')DB::table('products')->where('store_id',$s->id)->where('id',$p['id'])->decrement('stock',$p['quantity']);$ref='ord'.Str::lower(Str::random(30));DB::table('store_orders')->insert(['store_id'=>$s->id,'reference'=>$ref,'phone'=>$phone,'email'=>$state['email'],'amount'=>$total,'currency'=>$s->currency,'method'=>$state['method'],'address'=>$state['address']??null,'items'=>json_encode($items,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);$this->send($s->id,$phone,'Order '.$ref.' total '.$this->amount($total,$s->currency).'. Preparing secure checkout.');$state=['cart'=>[],'step'=>'browse'];}
 public function paymentConfirmed(object $s,object $o): void {$this->send($s->id,$o->phone,$this->receipt($o));}
}
