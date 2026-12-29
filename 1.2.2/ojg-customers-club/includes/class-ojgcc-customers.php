<?php
defined('ABSPATH') || exit;
final class OJGCC_Customers {
    private const PER_PAGE = 15;
    private static $admin_hooks = [];
    public static function boot(): void {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', static function () { echo '<div class="notice notice-warning"><p>باشگاه مشتریان OJG برای کارکرد به ووکامرس نیاز دارد.</p></div>'; });
            return;
        }
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('wp_ajax_ojgcc_customers_list', [__CLASS__, 'ajax_list']);
        add_action('wp_ajax_ojgcc_customer_detail', [__CLASS__, 'ajax_detail']);
        add_action('wp_ajax_ojgcc_customer_save', [__CLASS__, 'ajax_save']);
        add_action('wp_ajax_ojgcc_customer_export', [__CLASS__, 'ajax_export']);
    }
    private static function authorized(): void {
        if (!current_user_can('manage_woocommerce')) wp_send_json_error(['message'=>'دسترسی غیرمجاز'], 403);
        if (!check_ajax_referer('ojgcc_admin', 'nonce', false)) wp_send_json_error(['message'=>'نشست منقضی شده؛ صفحه را تازه‌سازی کنید.'], 403);
    }
    public static function menu(): void {
        $main_hook = add_menu_page('باشگاه مشتریان امید','باشگاه مشتریان امید','manage_woocommerce','ojgcc',[__CLASS__,'dashboard'],'dashicons-groups',56);
        self::$admin_hooks[] = $main_hook;
        add_submenu_page('ojgcc','داشبورد','داشبورد','manage_woocommerce','ojgcc',[__CLASS__,'dashboard']);
        self::$admin_hooks[] = add_submenu_page('ojgcc','مدیریت مشتریان','مشتریان','manage_woocommerce','ojgcc-customers',[__CLASS__,'page']);
    }
    public static function assets($hook): void {
        // Use actual hooks returned by add_menu_page/add_submenu_page, not guessed hook suffixes.
        if (!in_array($hook, self::$admin_hooks, true)) return;
        wp_enqueue_style('ojgcc-admin', OJGCC_URL.'assets/admin.css',[],OJGCC_VERSION);
        wp_enqueue_script('ojgcc-persian-digits', OJGCC_URL.'assets/persian-digits.js', [], OJGCC_VERSION, true);
        if (strpos($hook, 'ojgcc-customers') !== false) {
            wp_enqueue_script('ojgcc-admin',OJGCC_URL.'assets/admin.js',[],OJGCC_VERSION,true);
            wp_localize_script('ojgcc-admin','OJGCC_DATA',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ojgcc_admin'),'currency'=>get_woocommerce_currency_symbol()]);
        }
    }
    private static function shell($title, $subtitle): void {
        echo '<div class="wrap ojgcc" dir="rtl"><header class="ojgcc-hero"><h1>'.esc_html($title).'</h1><p>'.esc_html($subtitle).'</p></header>';
    }
    public static function dashboard(): void {
        if (!current_user_can('manage_woocommerce')) return;
        self::shell('باشگاه مشتریان امید','مرکز مدیریت ماژول‌های باشگاه');

        echo '<div class="ojgcc-cards"><article><small>ماژول فعال</small><strong>مدیریت مشتریان</strong><p>فهرست، پروفایل و ویرایش اطلاعات</p></article><article><small>ماژول‌های بعدی</small><strong>سیستم امتیازدهی</strong><p>ماژول دوم، تنظیم امتیاز و تاریخچه تراکنش‌ها</p></article></div><section class="ojgcc-panel"><h2>شروع کار</h2><p>در این نسخه فقط مدیریت مشتریان فعال است. جستجو، فیلتر، صفحه‌بندی و مشاهده پروفایل بدون بارگذاری مجدد صفحه انجام می‌شود.</p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ojgcc-customers')).'">ورود به مدیریت مشتریان</a></section><footer class="ojgcc-footer-version">نسخه '.esc_html(OJGCC_VERSION).'</footer></div>';
    }
    public static function page(): void {
        if (!current_user_can('manage_woocommerce')) return;
        self::shell('مدیریت مشتریان','جستجوی زنده، فیلتر هوشمند و پروفایل یکپارچه با ووکامرس');
        echo '<section class="ojgcc-panel"><div class="ojgcc-toolbar"><label>جستجوی مشتری<input id="ojgcc-search" type="search" placeholder="نام، ایمیل، موبایل یا شناسه کاربر" autocomplete="off"></label><label>وضعیت خرید<select id="ojgcc-status"><option value="all">همه مشتریان</option><option value="purchased">دارای خرید</option><option value="new">بدون خرید</option></select></label><label>مرتب‌سازی<select id="ojgcc-sort"><option value="newest">جدیدترین عضویت</option><option value="oldest">قدیمی‌ترین عضویت</option><option value="name">نام مشتری</option></select></label><button type="button" class="button" id="ojgcc-export">دریافت CSV</button></div><div id="ojgcc-feedback" role="status" aria-live="polite">در حال بارگذاری...</div><div class="ojgcc-tablewrap"><table class="widefat striped"><thead><tr><th>مشتری</th><th>موبایل</th><th>ایمیل</th><th>تعداد سفارش</th><th>مجموع خرید</th><th>امتیاز مشتری</th><th>عضویت</th><th>عملیات</th></tr></thead><tbody id="ojgcc-rows"></tbody></table></div><div class="ojgcc-pagination"><button type="button" class="button" id="ojgcc-prev">قبلی</button><span id="ojgcc-page-label"></span><button type="button" class="button" id="ojgcc-next">بعدی</button></div></section><div id="ojgcc-modal" class="ojgcc-modal" hidden><div class="ojgcc-modal-backdrop" data-close="1"></div><section class="ojgcc-dialog" role="dialog" aria-modal="true" aria-labelledby="ojgcc-dialog-title"><div class="ojgcc-dialog-head"><h2 id="ojgcc-dialog-title">پروفایل مشتری</h2><button type="button" class="button" id="ojgcc-close">بستن</button></div><div id="ojgcc-detail" aria-live="polite"></div></section></div></div>';
    }
    private static function matching_users(string $search, string $sort): array {
        $args = ['fields'=>'ID','number'=>-1,'orderby'=>$sort==='name'?'display_name':'registered','order'=>$sort==='oldest'?'ASC':'DESC'];
        if ($search !== '') {
            $args['search']='*'.$search.'*';
            $args['search_columns']=['user_login','user_email','display_name','ID'];
        }
        $users=get_users($args);
        if ($search !== '') {
            $meta_ids=get_users(['fields'=>'ID','number'=>-1,'meta_query'=>['relation'=>'OR', ['key'=>'first_name','value'=>$search,'compare'=>'LIKE'],['key'=>'last_name','value'=>$search,'compare'=>'LIKE'],['key'=>'billing_phone','value'=>$search,'compare'=>'LIKE']]]);
            $ids=array_unique(array_merge(array_map('intval',$users),array_map('intval',$meta_ids)));
            $users=$ids;
        }
        return array_values(array_map('intval',$users));
    }
    private static function customer_data(int $id): array {
        $user=get_userdata($id); if (!$user) return [];
        $customer=new WC_Customer($id);
        $name=trim($customer->get_first_name().' '.$customer->get_last_name());
        if (!$name) $name=$user->display_name;
        $count = (int) $customer->get_order_count();
        $total = (float) $customer->get_total_spent();
        return ['id'=>$id,'name'=>$name,'first_name'=>$customer->get_first_name(),'last_name'=>$customer->get_last_name(),'email'=>$user->user_email,'phone'=>$customer->get_billing_phone(),'orders'=>$count,'points'=>OJGCC_Points::balance($id),'spent'=>wp_strip_all_tags(wc_price($total)),'registered'=>mysql2date('Y/m/d',$user->user_registered),'city'=>$customer->get_billing_city(),'address'=>$customer->get_billing_address_1()];
    }
    public static function ajax_list(): void {
        self::authorized();
        $search=sanitize_text_field(wp_unslash($_POST['search']??'')); $search=substr($search,0,240);
        $sort=sanitize_key($_POST['sort']??'newest'); if (!in_array($sort,['newest','oldest','name'],true)) $sort='newest';
        $status=sanitize_key($_POST['status']??'all'); if (!in_array($status,['all','purchased','new'],true)) $status='all';
        $page=max(1,min(100000,absint($_POST['page']??1)));
        $ids=self::matching_users($search,$sort); $matched=[];
        foreach ($ids as $id) {
            $data=self::customer_data($id); if (!$data) continue;
            if ($status==='purchased' && $data['orders']===0) continue;
            if ($status==='new' && $data['orders']>0) continue;
            $matched[]=$data;
        }
        $total=count($matched); $pages=max(1,(int)ceil($total/self::PER_PAGE)); $page=min($page,$pages);
        wp_send_json_success(['rows'=>array_slice($matched,($page-1)*self::PER_PAGE,self::PER_PAGE),'total'=>$total,'page'=>$page,'pages'=>$pages]);
    }
    public static function ajax_detail(): void {
        self::authorized(); $id=absint($_POST['id']??0); $data=self::customer_data($id);
        if (!$data) wp_send_json_error(['message'=>'مشتری پیدا نشد.'],404);
        wp_send_json_success($data);
    }
    public static function ajax_save(): void {
        self::authorized(); $id=absint($_POST['id']??0); $user=get_userdata($id);
        if (!$user) wp_send_json_error(['message'=>'مشتری پیدا نشد.'],404);
        $first=sanitize_text_field(wp_unslash($_POST['first_name']??''));
        $last=sanitize_text_field(wp_unslash($_POST['last_name']??''));
        $phone=sanitize_text_field(wp_unslash($_POST['phone']??''));
        if (strlen($phone)>30) wp_send_json_error(['message'=>'شماره موبایل معتبر نیست.'],400);
        $customer=new WC_Customer($id); $customer->set_first_name($first);$customer->set_last_name($last);$customer->set_billing_phone($phone);$customer->save();
        wp_send_json_success(['message'=>'اطلاعات مشتری ذخیره شد.','customer'=>self::customer_data($id)]);
    }
    public static function ajax_export(): void {
        self::authorized();
        $search=sanitize_text_field(wp_unslash($_POST['search']??''));
        $status=sanitize_key($_POST['status']??'all');
        $sort=sanitize_key($_POST['sort']??'newest');
        if(!in_array($sort,['newest','oldest','name'],true)) $sort='newest';
        $rows=[];
        foreach(self::matching_users(substr($search,0,240),$sort) as $id){$d=self::customer_data($id);if(!$d)continue;if($status==='purchased'&&!$d['orders'])continue;if($status==='new'&&$d['orders'])continue;$rows[]=$d;}
        $file=fopen('php://temp','w+'); fwrite($file,"\xEF\xBB\xBF");fputcsv($file,['شناسه','نام','ایمیل','موبایل','تعداد سفارش','تاریخ عضویت']);
        foreach($rows as $d){$values=[$d['id'],$d['name'],$d['email'],$d['phone'],$d['orders'],$d['registered']];$values=array_map(static function($v){$v=(string)$v;return preg_match('/^[=+@\-\t\r]/u',$v)?"'".$v:$v;},$values);fputcsv($file,$values);}
        rewind($file);$csv=stream_get_contents($file);fclose($file);
        wp_send_json_success(['filename'=>'ojgcc-customers.csv','content'=>base64_encode($csv)]);
    }
}
