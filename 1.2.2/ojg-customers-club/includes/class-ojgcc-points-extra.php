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
  add_action('wp_ajax_ojgcc_points_report',[__CLASS__,'report']);add_action('wp_ajax_ojgcc_points_select',[__CLASS__,'select']);
  add_action('admin_post_ojgcc_points_csv',[__CLASS__,'csv']);
  add_shortcode('ojgcc_points',[__CLASS__,'shortcode']);
  add_action('ojgcc_points_expire_daily',[__CLASS__,'expire']);
  if(!wp_next_scheduled('ojgcc_points_expire_daily'))wp_schedule_event(time()+3600,'daily','ojgcc_points_expire_daily');
 }
 public static function assets($hook): void {if(strpos((string)$hook,'ojgcc-points-report')===false && strpos((string)$hook,'ojgcc-points-extra')===false)return;wp_enqueue_script('ojgcc-points-report',OJGCC_URL.'assets/points-report.js',[],OJGCC_VERSION,true);wp_enqueue_script('ojgcc-points-select',OJGCC_URL.'assets/points-select.js',[],OJGCC_VERSION,true);wp_localize_script('ojgcc-points-report','ojgccReport',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ojgcc_points_report')]);}
 public static function settings(): array {return wp_parse_args(get_option('ojgcc_points_extra',[]),['signup'=>0,'first'=>0,'review'=>0,'expiry_days'=>0,'rounding'=>'floor','round_to'=>1,'include_shipping'=>0,'include_tax'=>0,'product_exclude'=>'','category_exclude'=>'']);}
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
  $data=['round_to'=>max(1,min(1000000000,absint(self::ascii($_POST['round_to']??1))))];foreach(['signup','first','review','expiry_days'] as $k)$data[$k]=min(1000000,absint(self::ascii($_POST[$k]??0)));
  $data['rounding']=in_array($_POST['rounding']??'floor',['floor','round','ceil'],true)?$_POST['rounding']:'floor';
  foreach(['include_shipping','include_tax'] as $k)$data[$k]=isset($_POST[$k])?1:0;
  foreach(['product_exclude','category_exclude'] as $k)$data[$k]=implode(',',array_map('absint',array_filter(explode(',',str_replace(['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],range(0,9),sanitize_text_field(wp_unslash($_POST[$k]??'')))))));
  update_option('ojgcc_points_extra',$data,false);wp_safe_redirect(admin_url('admin.php?page=ojgcc-points-extra&saved=1'));exit;
 }
 public static function menu(): void {add_submenu_page('ojgcc','قوانین امتیازدهی','قوانین امتیاز','manage_woocommerce','ojgcc-points-extra',[__CLASS__,'page']);add_submenu_page('ojgcc','گزارش امتیازها','گزارش امتیازها','manage_woocommerce','ojgcc-points-report',[__CLASS__,'report_page']);}
 public static function page(): void {
  if(!current_user_can('manage_woocommerce'))return;$s=self::settings();echo '<div class="wrap ojgcc" dir="rtl"><header class="ojgcc-hero"><h1>تنظیمات پیشرفته امتیاز</h1><p>پاداش فعالیت‌ها و محاسبه سفارش</p></header><section class="ojgcc-panel"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ojgcc_extra_settings">';wp_nonce_field('ojgcc_extra_settings');
  foreach(['signup'=>'امتیاز ثبت‌نام','first'=>'امتیاز اولین خرید','review'=>'امتیاز دیدگاه تأییدشده','expiry_days'=>'انقضا پس از چند روز (صفر: بدون انقضا)'] as $k=>$label)echo '<p><label>'.esc_html($label).'<br><input type="number" min="0" name="'.esc_attr($k).'" value="'.esc_attr($s[$k]).'"></label></p>';
  echo '<p><label>روش گرد کردن <select name="rounding">';foreach(['floor'=>'رو به پایین','round'=>'نزدیک‌ترین','ceil'=>'رو به بالا'] as $k=>$v)echo '<option value="'.$k.'" '.selected($s['rounding'],$k,false).'>'.$v.'</option>';echo '</select></label></p>';
  foreach(['include_shipping'=>'هزینه ارسال در مبنای امتیاز لحاظ شود','include_tax'=>'مالیات در مبنای امتیاز لحاظ شود'] as $k=>$v)echo '<p><label><input type="checkbox" name="'.$k.'" '.checked($s[$k],1,false).'> '.esc_html($v).'</label></p>';
  foreach(['product_exclude'=>'محصولات مستثنی','category_exclude'=>'دسته‌های مستثنی'] as $k=>$label){
   $ids=array_filter(array_map('absint',explode(',',(string)$s[$k])));
   echo '<div class="ojgcc-selectbox" data-field="'.esc_attr($k).'" data-kind="'.($k==='product_exclude'?'product':'category').'"><label><strong>'.esc_html($label).'</strong><br><input type="search" class="ojgcc-select-search" placeholder="جستجو بر اساس نام..."></label><div class="ojgcc-select-results" role="listbox"></div><div class="ojgcc-selected">';
   foreach($ids as $id){$name=$k==='product_exclude'?get_the_title($id):get_term_field('name',$id,'product_cat');if(is_wp_error($name)||!$name)$name='مورد '.$id;echo '<span class="ojgcc-chip" data-id="'.esc_attr($id).'">'.esc_html($name).' <button type="button" class="ojgcc-remove" aria-label="حذف">×</button></span>';}
   echo '</div><input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr(implode(',',$ids)).'"></div>';
  }
  echo '<p><label>مضرب گرد کردن امتیاز (مثلاً ۱۰، ۱۰۰۰ یا ۵۰۰۰۰)<br><input type="text" inputmode="numeric" name="round_to" value="'.esc_attr($s['round_to']).'"></label></p>';
  echo '<button class="button button-primary">ذخیره تنظیمات</button></form></section><p class="ojgcc-footer-version">نسخه '.esc_html(OJGCC_VERSION).'</p></div>';
 }
 private static function check(): void {if(!current_user_can('manage_woocommerce')||!check_ajax_referer('ojgcc_points_report','nonce',false))wp_send_json_error(['message'=>'دسترسی غیرمجاز'],403);}
 private static function rows($search,$type,$limit=50,$offset=0): array {
  global $wpdb;$where=' WHERE 1=1 ';$args=[];
  if($type!==''){$where.=' AND p.event_key=%s';$args[]=$type;}
  if($search!==''){$like='%'.$wpdb->esc_like($search).'%';$where.=' AND (u.user_login LIKE %s OR u.display_name LIKE %s OR fn.meta_value LIKE %s OR ln.meta_value LIKE %s OR p.event_id LIKE %s OR p.note LIKE %s)';for($i=0;$i<6;$i++)$args[]=$like;}
  $sql="SELECT p.id,p.user_id,p.amount,p.event_key,p.event_id,p.note,p.created_at,u.user_login,COALESCE(fn.meta_value,'') AS first_name,COALESCE(ln.meta_value,'') AS last_name FROM ".self::table()." p LEFT JOIN {$wpdb->users} u ON u.ID=p.user_id LEFT JOIN {$wpdb->usermeta} fn ON fn.user_id=p.user_id AND fn.meta_key='first_name' LEFT JOIN {$wpdb->usermeta} ln ON ln.user_id=p.user_id AND ln.meta_key='last_name'".$where.' ORDER BY p.id DESC LIMIT %d OFFSET %d' ;$args[]=$limit;$args[]=$offset;
  return $wpdb->get_results($wpdb->prepare($sql,$args),ARRAY_A)?:[];
 }
 public static function ascii($value): string {return strtr((string)$value,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);}
 public static function select(): void {self::check();$kind=sanitize_key($_POST['kind']??'');$q=sanitize_text_field(wp_unslash($_POST['q']??''));if(mb_strlen($q)<2)wp_send_json_success([]);if($kind==='product'){$posts=get_posts(['post_type'=>'product','post_status'=>'publish','s'=>$q,'posts_per_page'=>15,'fields'=>'ids']);$items=array_map(static function($id){return ['id'=>$id,'label'=>get_the_title($id)];},$posts);}elseif($kind==='category'){$terms=get_terms(['taxonomy'=>'product_cat','hide_empty'=>false,'search'=>$q,'number'=>15]);$items=is_wp_error($terms)?[]:array_map(static function($term){return ['id'=>$term->term_id,'label'=>$term->name];},$terms);}else wp_send_json_error(['message'=>'نوع نامعتبر'],400);wp_send_json_success($items);}
 public static function report(): void {self::check();$q=sanitize_text_field(wp_unslash($_POST['q']??''));$type=sanitize_key($_POST['type']??'');$page=max(1,absint($_POST['page']??1));wp_send_json_success(['rows'=>self::rows($q,$type,50,($page-1)*50),'page'=>$page]);}
 public static function report_page(): void {
  if(!current_user_can('manage_woocommerce'))return;echo '<div class="wrap ojgcc" dir="rtl"><header class="ojgcc-hero"><h1>گزارش تراکنش‌های امتیاز</h1></header><section class="ojgcc-panel"><div class="ojgcc-toolbar"><label>جستجو <input type="search" id="ojgcc-report-q" placeholder="نام کاربری، نام مشتری، سفارش یا توضیح"></label><label>نوع <select id="ojgcc-report-type"><option value="">همه</option><option value="order_points">خرید</option><option value="manual_points">دستی</option><option value="refund_points">مرجوعی</option><option value="signup">ثبت‌نام</option><option value="first_purchase">اولین خرید</option><option value="review">دیدگاه</option><option value="expiry">انقضا</option></select></label><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=ojgcc_points_csv'),'ojgcc_points_csv')).'">دریافت CSV</a></div><div class="ojgcc-tablewrap"><table class="widefat striped"><thead><tr><th>مشتری</th><th>تغییر</th><th>نوع</th><th>ارجاع</th><th>توضیح</th><th>تاریخ</th></tr></thead><tbody id="ojgcc-report-rows"></tbody></table></div><button class="button" type="button" id="ojgcc-report-more">صفحه بعد</button><p id="ojgcc-report-status" aria-live="polite"></p></section></div>';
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
