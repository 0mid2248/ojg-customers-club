<?php
defined('ABSPATH') || exit;
final class OJGCC_Points {
 const DB_VERSION='1';
 public static function init(): void {
  add_action('admin_menu',[__CLASS__,'menu'],20);
  add_action('admin_enqueue_scripts',[__CLASS__,'assets']);
  add_action('admin_init',[__CLASS__,'upgrade']);
  add_action('admin_post_ojgcc_points_settings',[__CLASS__,'save_settings']);
  add_action('wp_ajax_ojgcc_points_lookup',[__CLASS__,'lookup']);
  add_action('wp_ajax_ojgcc_points_adjust',[__CLASS__,'adjust']);
  add_action('wp_ajax_ojgcc_points_history',[__CLASS__,'history']);
  add_action('woocommerce_order_status_completed',[__CLASS__,'award']);
  add_action('woocommerce_order_refunded',[__CLASS__,'refund'],10,2);
 }
 public static function install(): void {
  global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();$t=$wpdb->prefix.'ojgcc_points';
  dbDelta("CREATE TABLE $t (
   id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
   user_id bigint(20) unsigned NOT NULL,
   amount bigint(20) NOT NULL,
   event_key varchar(80) NOT NULL,
   event_id varchar(120) NOT NULL,
   note text NOT NULL,
   actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
   created_at datetime NOT NULL,
   PRIMARY KEY  (id),
   UNIQUE KEY event_once (event_key,event_id),
   KEY user_date (user_id,created_at)
  ) $c;");
  add_option('ojgcc_points_options',['enabled'=>0,'divisor'=>100000,'min_order'=>0,'max_points'=>0]);
  update_option('ojgcc_points_db',self::DB_VERSION,false);
 }
 public static function upgrade(): void {if(current_user_can('manage_woocommerce') && get_option('ojgcc_points_db')!==self::DB_VERSION)self::install();}
 private static function opts(): array {return wp_parse_args(get_option('ojgcc_points_options',[]),['enabled'=>0,'divisor'=>100000,'min_order'=>0,'max_points'=>0]);}
 private static function table(): string {global $wpdb;return $wpdb->prefix.'ojgcc_points';}
 public static function balance(int $uid): int {global $wpdb;return (int)$wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(amount),0) FROM '.self::table().' WHERE user_id=%d',$uid));}
 public static function post(int $uid,int $amount,string $key,string $ref,string $note) {
  global $wpdb;
  if(!$uid||!get_userdata($uid)||!$amount||!$key||!$ref||strlen($key)>80||strlen($ref)>120)return new WP_Error('invalid','اطلاعات تراکنش معتبر نیست.');
  // Prevent negative balances; order rewards have unique event identifiers.
  if($amount<0 && self::balance($uid)<abs($amount))return new WP_Error('balance','امتیاز کافی نیست.');
  $ok=$wpdb->insert(self::table(),['user_id'=>$uid,'amount'=>$amount,'event_key'=>$key,'event_id'=>$ref,'note'=>sanitize_textarea_field($note),'actor_id'=>get_current_user_id(),'created_at'=>current_time('mysql')],['%d','%d','%s','%s','%s','%d','%s']);
  return $ok?(int)$wpdb->insert_id:new WP_Error('duplicate','این رویداد قبلاً ثبت شده یا ذخیره ناموفق بوده است.');
 }
 public static function award($order_id): void {
  $o=wc_get_order($order_id);$s=self::opts();if(!$o||!$o->get_user_id()||!$s['enabled'])return;
  $x=class_exists('OJGCC_Points_Extra')?OJGCC_Points_Extra::settings():[];
  $excluded=array_filter(array_map('absint',explode(',',(string)($x['product_exclude']??''))));
  $cats=array_filter(array_map('absint',explode(',',(string)($x['category_exclude']??''))));
  $base=0.0;
  foreach($o->get_items('line_item') as $item){
   $pid=(int)$item->get_product_id();$vid=(int)$item->get_variation_id();
   if(in_array($pid,$excluded,true)||in_array($vid,$excluded,true))continue;
   if($cats && array_intersect($cats,wp_get_post_terms($pid,'product_cat',['fields'=>'ids'])))continue;
   $base+=(float)$item->get_total();
   if(!empty($x['include_tax']))$base+=(float)$item->get_total_tax();
  }
  if(!empty($x['include_shipping']))$base+=(float)$o->get_shipping_total()+(!empty($x['include_tax'])?(float)$o->get_shipping_tax():0);
  if($base<(int)$s['min_order'])return;
  $raw=$base/max(1,(int)$s['divisor']);
  $mode=$x['rounding']??'floor';$amount=(int)($mode==='ceil'?ceil($raw):($mode==='round'?round($raw):floor($raw)));
  if(!empty($x['round_to']) && (int)$x['round_to']>1){$step=(int)$x['round_to'];$amount=(int)(($mode==='ceil'?ceil($amount/$step):($mode==='round'?round($amount/$step):floor($amount/$step)))*$step);}
  if((int)$s['max_points']>0)$amount=min($amount,(int)$s['max_points']);
  if($amount>0)self::post((int)$o->get_user_id(),$amount,'order_points',(string)$order_id,'امتیاز سفارش '.$order_id);
 }
 public static function refund($order_id,$refund_id): void {
  global $wpdb;$o=wc_get_order($order_id);$refund=wc_get_order($refund_id);if(!$o||!$refund||!$o->get_user_id())return;
  $original=(int)$wpdb->get_var($wpdb->prepare('SELECT amount FROM '.self::table().' WHERE event_key=%s AND event_id=%s','order_points',(string)$order_id));
  if(!$original)return;
  $total=(float)$o->get_total();if($total<=0)return;
  $all_refunded=0.0;foreach($o->get_refunds() as $one)$all_refunded+=abs((float)$one->get_amount());
  $already=(int)$wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(amount),0) FROM '.self::table().' WHERE event_key=%s AND note LIKE %s','refund_points','%'.$wpdb->esc_like('سفارش '.$order_id).'%'));
  $target=max(0,min($original,(int)round($original*min(1,$all_refunded/$total)))+ $already);
  if(!$target)return;
  $uid=(int)$o->get_user_id();$available=self::balance($uid);
  if($available<$target){$o->add_order_note('OJG: امتیاز کافی برای اصلاح مرجوعی شماره '.$refund_id.' وجود ندارد. نیازمند بررسی مدیر.');return;}
  self::post($uid,-$target,'refund_points',(string)$refund_id,'اصلاح امتیاز مرجوعی سفارش '.$order_id.' / مرجوعی '.$refund_id);
 }
 public static function combined_page(): void {self::page();}
 public static function menu(): void {add_submenu_page('ojgcc','سیستم امتیازدهی','امتیازها','manage_woocommerce','ojgcc-points',[__CLASS__,'combined_page']);}
 public static function assets($hook): void {if(strpos((string)$hook,'ojgcc-points')===false)return;wp_enqueue_style('ojgcc-admin',OJGCC_URL.'assets/admin.css',[],OJGCC_VERSION);wp_enqueue_script('ojgcc-persian-digits',OJGCC_URL.'assets/persian-digits.js',[],OJGCC_VERSION,true);wp_enqueue_script('ojgcc-points',OJGCC_URL.'assets/points.js',[],OJGCC_VERSION,true);wp_localize_script('ojgcc-points','OJG_POINTS',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ojgcc_points')]);}
 private static function check(): void {if(!current_user_can('manage_woocommerce'))wp_send_json_error(['message'=>'دسترسی غیرمجاز'],403);if(!check_ajax_referer('ojgcc_points','nonce',false))wp_send_json_error(['message'=>'نشست منقضی شده است.'],403);}
 public static function save_settings(): void {if(!current_user_can('manage_woocommerce'))wp_die('Forbidden');check_admin_referer('ojgcc_points_settings');update_option('ojgcc_points_options',['enabled'=>isset($_POST['enabled'])?1:0,'divisor'=>max(1,absint($_POST['divisor']??100000)),'min_order'=>absint($_POST['min_order']??0),'max_points'=>absint($_POST['max_points']??0)]);wp_safe_redirect(admin_url('admin.php?page=ojgcc-points&saved=1'));exit;}
 public static function lookup(): void {self::check();$q=sanitize_text_field(wp_unslash($_POST['q']??''));if(strlen($q)<2)wp_send_json_success(['rows'=>[]]);$users=get_users(['number'=>12,'search'=>'*'.$q.'*','search_columns'=>['user_login','user_email','display_name']]);$rows=[];foreach($users as $u)$rows[]=['id'=>$u->ID,'name'=>$u->display_name,'email'=>$u->user_email,'balance'=>self::balance((int)$u->ID)];wp_send_json_success(['rows'=>$rows]);}
 public static function adjust(): void {self::check();$uid=absint($_POST['id']??0);$amount=(int)($_POST['amount']??0);$note=sanitize_textarea_field(wp_unslash($_POST['note']??''));if(!$note)wp_send_json_error(['message'=>'ثبت دلیل تغییر امتیاز الزامی است.'],400);$result=self::post($uid,$amount,'manual_points',wp_generate_uuid4(),$note);if(is_wp_error($result))wp_send_json_error(['message'=>$result->get_error_message()],400);wp_send_json_success(['message'=>'تراکنش ثبت شد.','balance'=>self::balance($uid)]);}
 public static function history(): void {self::check();global $wpdb;$uid=absint($_POST['id']??0);$rows=$wpdb->get_results($wpdb->prepare('SELECT amount,note,created_at FROM '.self::table().' WHERE user_id=%d ORDER BY id DESC LIMIT 30',$uid),ARRAY_A);wp_send_json_success(['rows'=>$rows,'balance'=>self::balance($uid)]);}
 public static function page(): void {
  if(!current_user_can('manage_woocommerce'))return;$s=self::opts();
  echo '<div class="wrap ojgcc" dir="rtl"><header class="ojgcc-hero"><h1>سیستم امتیازدهی</h1><p>تنظیم قوانین پایه و مدیریت امتیاز مشتریان</p></header><div class="ojgcc-cards"><section class="ojgcc-panel"><h2>قوانین امتیاز خرید</h2>';
  if(isset($_GET['saved']))echo '<p>تنظیمات ذخیره شد.</p>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ojgcc_points_settings">';wp_nonce_field('ojgcc_points_settings');
  echo '<p><label><input type="checkbox" name="enabled" '.checked($s['enabled'],1,false).'> امتیازدهی خودکار سفارش‌های تکمیل‌شده</label></p>';
  foreach(['divisor'=>'مبلغ خرید به ازای هر امتیاز (واحد پول فروشگاه)','min_order'=>'حداقل مبلغ خرید','max_points'=>'سقف امتیاز هر سفارش (صفر = نامحدود)'] as $k=>$label)echo '<p><label>'.esc_html($label).'<br><input type="number" min="'.($k==='divisor'?'1':'0').'" name="'.esc_attr($k).'" value="'.esc_attr($s[$k]).'" required></label></p>';
  echo '<button class="button button-primary">ذخیره تنظیمات</button></form></section><section class="ojgcc-panel"><h2>اصلاح دستی امتیاز</h2><label>جستجوی مشتری<input type="search" id="ojgcc-points-search" placeholder="نام یا ایمیل" autocomplete="off"></label><div id="ojgcc-points-results" aria-live="polite"></div><form id="ojgcc-points-form"><input type="hidden" name="id" id="ojgcc-points-id"><p id="ojgcc-points-selected">مشتری انتخاب نشده است.</p><label>مقدار مثبت یا منفی<br><input type="number" name="amount" required></label><p><label>دلیل تغییر<br><textarea name="note" required rows="3" style="width:100%"></textarea></label></p><button type="submit" class="button button-primary">ثبت تراکنش</button></form><p id="ojgcc-points-feedback" role="status"></p></section></div><section class="ojgcc-panel"><h2>تاریخچه امتیاز مشتری</h2><div id="ojgcc-points-history">برای نمایش تاریخچه، مشتری را جستجو و انتخاب کنید.</div></section></div>';
 }
}
