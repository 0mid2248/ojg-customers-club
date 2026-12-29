<?php
defined('ABSPATH') || exit;
final class OJGCC_Points_Extra {
 public static function init(): void {
  add_action('user_register',[__CLASS__,'registration']);
  add_action('transition_comment_status',[__CLASS__,'comment'],10,3);
  add_action('woocommerce_order_status_completed',[__CLASS__,'first_order'],25);
  add_action('admin_post_ojgcc_extra_settings',[__CLASS__,'save']);
  add_action('admin_menu',[__CLASS__,'menu'],30);
  add_action('admin_enqueue_scripts',[__CLASS__,'assets']);
  add_action('wp_ajax_ojgcc_points_report',[__CLASS__,'report']);
  add_action('admin_post_ojgcc_points_csv',[__CLASS__,'csv']);
  add_shortcode('ojgcc_points',[__CLASS__,'shortcode']);
  add_action('ojgcc_points_expire_daily',[__CLASS__,'expire']);
  if(!wp_next_scheduled('ojgcc_points_expire_daily'))wp_schedule_event(time()+3600,'daily','ojgcc_points_expire_daily');
 }
 public static function assets($hook): void {if(strpos((string)$hook,'ojgcc-points-report')===false)return;wp_enqueue_script('ojgcc-points-report',OJGCC_URL.'assets/points-report.js',[],OJGCC_VERSION,true);wp_localize_script('ojgcc-points-report','ojgccReport',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ojgcc_points')]);}
 public static function settings(): array {return wp_parse_args(get_option('ojgcc_points_extra',[]),['signup'=>0,'first'=>0,'review'=>0,'expiry_days'=>0,'rounding'=>'floor','include_shipping'=>0,'include_tax'=>0,'product_exclude'=>'','category_exclude'=>'']);}
 private static function table(): string {global $wpdb;return $wpdb->prefix.'ojgcc_points';}
 public static function registration($uid): void {$s=self::settings();if((int)$s['signup']>0)OJGCC_Points::post((int)$uid,(int)$s['signup'],'signup',(string)$uid,'پاداش ثبت‌نام');}
 public static function comment($new,$old,$comment): void {if($new!=='approved'||$old==='approved'||$comment->comment_type!=='review'||!$comment->user_id)return;$s=self::settings();if((int)$s['review']>0)OJGCC_Points::post((int)$comment->user_id,(int)$s['review'],'review',(string)$comment->comment_ID,'امتیاز دیدگاه تأییدشده');}
 public static function first_order($id): void {
  $s=self::settings();if((int)$s['first']<=0)return;$o=wc_get_order($id);if(!$o||!$o->get_user_id())return;
  $orders=wc_get_orders(['customer_id'=>$o->get_user_id(),'status'=>['completed'],'limit'=>2,'return'=>'ids']);
  if(count($orders)===1 && (int)$orders[0]===(int)$id)OJGCC_Points::post((int)$o->get_user_id(),(int)$s['first'],'first_purchase',(string)$o->get_user_id(),'پاداش اولین خرید');
 }
 public static function save(): void {
  if(!current_user_can('manage_woocommerce'))wp_die('دسترسی غیرمجاز');check_admin_referer('ojgcc_extra_settings');
  $data=[];foreach(['signup','first','review','expiry_days'] as $k)$data[$k]=min(1000000,absint($_POST[$k]??0));
  $data['rounding']=in_array($_POST['rounding']??'floor',['floor','round','ceil'],true)?$_POST['rounding']:'floor';
  foreach(['include_shipping','include_tax'] as $k)$data[$k]=isset($_POST[$k])?1:0;
  foreach(['product_exclude','category_exclude'] as $k)$data[$k]=implode(',',array_map('absint',array_filter(explode(',',str_replace(['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],range(0,9),sanitize_text_field(wp_unslash($_POST[$k]??'')))))));
  update_option('ojgcc_points_extra',$data,false);wp_safe_redirect(admin_url('admin.php?page=ojgcc-points-extra&saved=1'));exit;
 }
 public static function menu(): void {add_submenu_page('ojgcc','تنظیمات پیشرفته امتیاز','تنظیمات امتیاز','manage_woocommerce','ojgcc-points-extra',[__CLASS__,'page']);add_submenu_page('ojgcc','گزارش امتیازها','گزارش امتیازها','manage_woocommerce','ojgcc-points-report',[__CLASS__,'report_page']);}
 public static function page(): void {
  if(!current_user_can('manage_woocommerce'))return;$s=self::settings();echo '<div class="wrap ojgcc" dir="rtl"><header class="ojgcc-hero"><h1>تنظیمات پیشرفته امتیاز</h1><p>پاداش فعالیت‌ها و محاسبه سفارش</p></header><section class="ojgcc-panel"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ojgcc_extra_settings">';wp_nonce_field('ojgcc_extra_settings');
  foreach(['signup'=>'امتیاز ثبت‌نام','first'=>'امتیاز اولین خرید','review'=>'امتیاز دیدگاه تأییدشده','expiry_days'=>'انقضا پس از چند روز (صفر: بدون انقضا)'] as $k=>$label)echo '<p><label>'.esc_html($label).'<br><input type="number" min="0" name="'.esc_attr($k).'" value="'.esc_attr($s[$k]).'"></label></p>';
  echo '<p><label>روش گرد کردن <select name="rounding">';foreach(['floor'=>'رو به پایین','round'=>'نزدیک‌ترین','ceil'=>'رو به بالا'] as $k=>$v)echo '<option value="'.$k.'" '.selected($s['rounding'],$k,false).'>'.$v.'</option>';echo '</select></label></p>';
  foreach(['include_shipping'=>'هزینه ارسال در مبنای امتیاز لحاظ شود','include_tax'=>'مالیات در مبنای امتیاز لحاظ شود'] as $k=>$v)echo '<p><label><input type="checkbox" name="'.$k.'" '.checked($s[$k],1,false).'> '.esc_html($v).'</label></p>';
  foreach(['product_exclude'=>'شناسه محصولات مستثنی (با کاما جدا کنید)','category_exclude'=>'شناسه دسته‌های مستثنی (با کاما جدا کنید)'] as $k=>$v)echo '<p><label>'.esc_html($v).'<br><input type="text" name="'.$k.'" value="'.esc_attr($s[$k]).'"></label></p>';
  echo '<button class="button button-primary">ذخیره تنظیمات</button></form></section><p class="ojgcc-footer-version">نسخه '.esc_html(OJGCC_VERSION).'</p></div>';
 }
 private static function check(): void {if(!current_user_can('manage_woocommerce')||!check_ajax_referer('ojgcc_points','nonce',false))wp_send_json_error(['message'=>'دسترسی غیرمجاز'],403);}
 private static function rows($search,$type,$limit=50,$offset=0): array {
  global $wpdb;$where=' WHERE 1=1 ';$args=[];
  if($type!==''){$where.=' AND event_key=%s';$args[]=$type;}
  if($search!==''){$where.=' AND (user_id=%d OR event_id LIKE %s OR note LIKE %s)';$args[]=absint($search);$args[]='%'.$wpdb->esc_like($search).'%';$args[]='%'.$wpdb->esc_like($search).'%';}
  $sql='SELECT id,user_id,amount,event_key,event_id,note,created_at FROM '.self::table().$where.' ORDER BY id DESC LIMIT %d OFFSET %d';$args[]=$limit;$args[]=$offset;
  return $wpdb->get_results($wpdb->prepare($sql,$args),ARRAY_A)?:[];
 }
 public static function report(): void {self::check();$q=sanitize_text_field(wp_unslash($_POST['q']??''));$type=sanitize_key($_POST['type']??'');$page=max(1,absint($_POST['page']??1));wp_send_json_success(['rows'=>self::rows($q,$type,50,($page-1)*50),'page'=>$page]);}
 public static function report_page(): void {
  if(!current_user_can('manage_woocommerce'))return;echo '<div class="wrap ojgcc" dir="rtl"><header class="ojgcc-hero"><h1>گزارش تراکنش‌های امتیاز</h1></header><section class="ojgcc-panel"><div class="ojgcc-toolbar"><label>جستجو <input type="search" id="ojgcc-report-q" placeholder="شناسه مشتری، سفارش یا توضیح"></label><label>نوع <select id="ojgcc-report-type"><option value="">همه</option><option value="order_points">خرید</option><option value="manual_points">دستی</option><option value="refund_points">مرجوعی</option><option value="signup">ثبت‌نام</option><option value="first_purchase">اولین خرید</option><option value="review">دیدگاه</option><option value="expiry">انقضا</option></select></label><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=ojgcc_points_csv'),'ojgcc_points_csv')).'">دریافت CSV</a></div><div class="ojgcc-tablewrap"><table class="widefat striped"><thead><tr><th>مشتری</th><th>تغییر</th><th>نوع</th><th>ارجاع</th><th>توضیح</th><th>تاریخ</th></tr></thead><tbody id="ojgcc-report-rows"></tbody></table></div><button class="button" type="button" id="ojgcc-report-more">صفحه بعد</button><p id="ojgcc-report-status" aria-live="polite"></p></section></div>';
 }
 public static function csv(): void {if(!current_user_can('manage_woocommerce'))wp_die('Forbidden');check_admin_referer('ojgcc_points_csv');nocache_headers();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="ojg-points.csv"');$f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");fputcsv($f,['id','user_id','amount','type','reference','note','date']);foreach(self::rows('','',5000,0) as $row){$row['note']="'".$row['note'];fputcsv($f,$row);}fclose($f);exit;}
 public static function shortcode(): string {
  if(!is_user_logged_in())return '<p>برای مشاهده امتیازها وارد حساب کاربری شوید.</p>';
  $uid=get_current_user_id();global $wpdb;$rows=$wpdb->get_results($wpdb->prepare('SELECT amount,note,created_at FROM '.self::table().' WHERE user_id=%d ORDER BY id DESC LIMIT 20',$uid),ARRAY_A);
  $html='<section class="ojgcc" dir="rtl"><h3>امتیازهای من: '.esc_html(number_format_i18n(OJGCC_Points::balance($uid))).'</h3><ul>';
  foreach($rows as $r)$html.='<li>'.esc_html($r['note']).' | '.esc_html($r['amount']).' | '.esc_html($r['created_at']).'</li>';
  return $html.'</ul></section>';
 }
 public static function expire(): void {
  // Expiry requires per-grant remaining-balance accounting; do not debit an aggregate balance.
  return;
  $s=self::settings();$days=(int)$s['expiry_days'];if(!$days)return;
  global $wpdb;$cut=gmdate('Y-m-d H:i:s',current_time('timestamp',true)-$days*DAY_IN_SECONDS);
  $rows=$wpdb->get_results($wpdb->prepare('SELECT id,user_id,amount FROM '.self::table().' WHERE amount>0 AND created_at<%s AND event_key NOT IN (%s,%s) ORDER BY id ASC LIMIT 300',$cut,'expiry','refund_points'));
  foreach($rows as $r){$key='expiry:'.$r->id;$exists=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.self::table().' WHERE event_key=%s AND event_id=%s','expiry',$key));if($exists)continue;$amount=min((int)$r->amount,max(0,OJGCC_Points::balance((int)$r->user_id)));if($amount)OJGCC_Points::post((int)$r->user_id,-$amount,'expiry',$key,'انقضای امتیاز تراکنش '.$r->id);}
 }
}
