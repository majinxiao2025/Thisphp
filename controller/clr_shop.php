<?php
/**
 * 店铺资料：商户自己能改 店名、logo、标签、营业时间/状态、餐盒费、电话、地址、资质
 * 学校、食堂楼层、配送费、起送价、预计送达时间、上下架等由平台在代理后台设置，这里只显示
 * 数据：qd_shop(顾客端看得到，金额单位分) + qd_store(后台扩展表，id 与 qd_shop.id 相同)
 * 2026-10-25
 */
class clr_shop extends controller
{
    public function __construct()
    {
        parent::__construct();
        $this->user();
        $this->data->tab = 'shop';
    }

    public function index()
    {
        $sid = $this->data->user->shop->id;
        $this->syncExt($sid);
        $this->data->row = $this->db->rows("select s.id,s.name,s.logo,s.tags,s.canteen,s.floor,
                to_char(s.open_time,'HH24:MI') as open_time,to_char(s.close_time,'HH24:MI') as close_time,to_char(s.close_limit,'HH24:MI') as close_limit,
                s.delivery_fee,s.min_order,s.is_open::int as is_open,s.status as shop_status,sc.name as school_name,
                s.description,s.notice,s.notice_on,s.delivery_minutes,s.full_reduce,s.pickup_allowed,s.pickup_on,s.box_fee,s.box_free_count,s.book_tomorrow,s.pickup_periods,s.pickup_period_on,
                x.phone,x.address,x.business_name,x.license_img,x.food_license_img,x.food_license_end,x.health_cert_img,x.health_cert_end
            from qd_shop s left join qd_store x on x.id=s.id left join qd_school sc on sc.id=s.school_id where s.id=$sid")[0];
        $this->data->window = self::deliveryWindow($this->db);
        $this->page_view('店铺资料');
    }

    public function save()
    {
        $this->mustPost();
        $sid = $this->data->user->shop->id;
        $shop = [
            'name'=>$this->str('name',50),
            'logo'=>$this->str('logo'),
            'tags'=>array_slice(array_values(array_filter(array_map(fn($t)=>mb_substr(trim($t),0,10),preg_split('/[,，]/',$this->str('tags',200))),fn($t)=>$t!=='')),0,10),
            'open_time'=>$this->str('open_time',5),
            'close_time'=>$this->str('close_time',5),
            'is_open'=>$this->int('is_open') ? 'true' : 'false',
            'description'=>$this->str('description',200),
            'notice'=>$this->str('notice',500),
            'notice_on'=>$this->int('notice_on') ? 1 : 0,
            //满减（本店出钱）；到店自取要代理后台允许了才能打开
            'full_reduce'=>json_encode($this->fullReduce($this->str('full_reduce',200))),
            'pickup_on'=>$this->int('pickup_on') ? 1 : 0,
            //每份的默认餐盒费：菜品没单独设的按它收；代理后台也能改
            'box_fee'=>max(0,self::cents($this->money('box_fee'))),
            //一单前几份只收一份餐盒费，0 为不启用（batch33，计算见 api clr_order::create()）
            'box_free_count'=>min(99,max(0,$this->int('box_free_count'))),
            //可以预约明天（默认关闭只能约当天；代理后台也能改）
            'book_tomorrow'=>$this->int('book_tomorrow') ? 1 : 0,
            //自取时段（batch40）：外卖配送时段以外，这些时段里小程序只能下自取单
            'pickup_periods'=>json_encode($this->pickupPeriods($this->str('pickup_periods',100))),
            'pickup_period_on'=>$this->int('pickup_period_on') ? 1 : 0,
        ];
        $ext = [
            'phone'=>$this->str('phone',20),
            'address'=>$this->str('address'),
            'business_name'=>$this->str('business_name',100),
            'license_img'=>$this->str('license_img'),
            'food_license_img'=>$this->str('food_license_img'),
            'health_cert_img'=>$this->str('health_cert_img'),
        ];
        if($shop['name'] === ''){
            $this->fail('请填写店名');
        }
        foreach (['open_time'=>'营业开始时间','close_time'=>'营业结束时间'] as $k=>$label){
            if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$shop[$k])){
                $this->fail("{$label}应为 时:分，如 10:00");
            }
        }
        //营业结束时间不能晚于代理后台设的（batch39 close_limit，空为不限制）
        $limit = $this->db->rows("select to_char(close_limit,'HH24:MI') as l from qd_shop where id=".(int)$sid)[0]->l ?? null;
        if($limit !== null && $limit !== ''){
            if(self::dayMinutes($shop['close_time']) > self::dayMinutes($limit)){
                $this->fail("营业结束时间不能晚于 $limit（平台设置），可以改得更早");
            }
            if(self::dayMinutes($shop['open_time']) >= self::dayMinutes($shop['close_time'])){
                $this->fail('营业开始时间要早于结束时间');
            }
        }
        foreach (['logo'=>$shop['logo'],'license_img'=>$ext['license_img'],'food_license_img'=>$ext['food_license_img'],'health_cert_img'=>$ext['health_cert_img']] as $v){
            if($v !== '' && !preg_match('#^(https?://|/)[^\s"<>]*$#',$v)){
                $this->fail('图片地址需以 http(s):// 或 / 开头');
            }
        }
        foreach (['food_license_end'=>'餐饮许可到期日','health_cert_end'=>'健康证到期日'] as $k=>$label){
            $d = $this->str($k,10);
            if($d !== '' && !$this->isDate($d)){
                $this->fail("{$label}格式应为 2026-01-31");
            }
            $ext[$k] = $d !== '' ? $d : null;
        }
        //小程序商家列表用的 logo 缩略图，外链图片没有缩略图(空字符串)，顾客端会用原图
        $shop['logo_thumb'] = $shop['logo'] !== '' ? inClass('thumb')->forUrl($shop['logo']) : '';
        $this->syncExt($sid);
        $db = $this->db;
        $db->query('BEGIN');
        if(!$db->update('shop',['id'=>$sid],$shop) || !$db->update('store',['id'=>$sid],$ext)){
            $db->query('ROLLBACK');
            $this->fail('保存失败');
        }
        $db->query('COMMIT');
        $this->echo_json(['url'=>'/shop'],'已保存');
    }

    /**
     * 营业中/休息 开关
     */
    public function toggle()
    {
        $this->mustPost();
        if($this->str('field') !== 'is_open'){
            $this->fail('字段错误');
        }
        $on = $this->int('value') ? 'true' : 'false';
        $this->db->update('shop',['id'=>$this->data->user->shop->id],['is_open'=>$on]) ? $this->echo_json([],$on === 'true' ? '已开始营业' : '已暂停营业') : $this->fail('保存失败');
    }

    /**
     * 满减文字 → 档位：「20-3, 40-8」（元）→ [{"full":2000,"reduce":300}, ...]（分），减额要小于满额，最多 5 档
     * 与代理后台 clr_merchant::fullReduce() 规则一致
     * @param string $text
     * @return array
     */
    private function fullReduce(string $text): array
    {
        $tiers = [];
        foreach (preg_split('/[,，;；\s]+/u',trim($text),-1,PREG_SPLIT_NO_EMPTY) as $part){
            if(!preg_match('/^满?(\d+(?:\.\d{1,2})?)[-减](\d+(?:\.\d{1,2})?)$/u',$part,$m)){
                $this->fail("满减格式不对：$part（应写成 20-3，表示满 20 减 3）");
            }
            $full = self::cents($m[1]);
            $reduce = self::cents($m[2]);
            if($reduce <= 0 || $reduce >= $full){
                $this->fail("满减金额不对：$part（减的要小于满的）");
            }
            $tiers[$full] = ['full'=>$full,'reduce'=>$reduce];
        }
        ksort($tiers);
        return array_slice(array_values($tiers),0,5);
    }

    /**
     * 满减档位 → 编辑框里的文字「20-3, 40-8」
     * @param mixed $tiers qd_shop.full_reduce 解析出来的数组
     * @return string
     */
    /**
     * 时:分 → 一天里的第几分钟，比较营业时间早晚用；凌晨 5 点前算前一天营业到第二天（加 24 小时），如 01:00 晚于 23:00
     * @param string $t 已校验过的 时:分
     * @return int
     */
    private static function dayMinutes(string $t): int
    {
        [$h,$m] = array_map('intval',explode(':',$t));
        $n = $h * 60 + $m;
        return $n < 300 ? $n + 1440 : $n;
    }

    /**
     * 外卖每天的配送时段（代理后台「系统设置 → 订单相关设置」，qd_setting key=order 的 delivery_start / delivery_end），
     * 没保存过是 07:30 / 19:40，留空为不限制；与顾客端 api cls_qindian::deliveryWindow() 一致
     * @param cls_postgresql $db
     * @return array ['start'=>HH:MM 或 '', 'end'=>HH:MM 或 '']
     */
    public static function deliveryWindow($db): array
    {
        $raw = $db->rows("select value from qd_setting where key='order'")[0]->value ?? null;
        $saved = is_string($raw) ? json_decode($raw,true) : (is_array($raw) ? $raw : null);
        $out = [];
        foreach (['start'=>'07:30','end'=>'19:40'] as $k=>$default){
            $v = is_array($saved) && array_key_exists("delivery_$k",$saved) ? (string)$saved["delivery_$k"] : $default;
            $out[$k] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$v) ? $v : '';
        }
        return $out;
    }

    /**
     * 自取时段文字「06:00-07:30, 19:40-22:00」→ [{"start":"06:00","end":"07:30"}, ...]，按开始时间排好，最多 4 段
     * 每段开始早于结束（不跨 0 点）、互不重叠，并且在外卖配送时段以外；不对的直接报错
     * @param string $text
     * @return array
     */
    private function pickupPeriods(string $text): array
    {
        $parts = array_values(array_filter(array_map('trim',preg_split('/[,，、;；\s]+/u',$text)),fn($p)=>$p!==''));
        if(count($parts) > 4){
            $this->fail('自取时段最多 4 段');
        }
        $w = self::deliveryWindow($this->db);
        $list = [];
        foreach ($parts as $p){
            if(!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)[-~—－至到]+([01]?\d|2[0-3]):([0-5]\d)$/u',$p,$m)){
                $this->fail("自取时段「{$p}」格式不对，应为 06:00-07:30");
            }
            [$start,$end] = [sprintf('%02d:%s',$m[1],$m[2]),sprintf('%02d:%s',$m[3],$m[4])];
            if($start >= $end){
                $this->fail("自取时段「{$p}」开始要早于结束（不能跨过 0 点）");
            }
            if($w['start'] !== '' && $w['end'] !== '' && $start < $w['end'] && $end > $w['start']){
                $this->fail("自取时段「{$p}」和外卖配送时间 {$w['start']}-{$w['end']} 重叠了，只能设在这之前或之后");
            }
            $list[] = ['start'=>$start,'end'=>$end];
        }
        usort($list,fn($a,$b)=>strcmp($a['start'],$b['start']));
        for($i = 1; $i < count($list); $i++){
            if($list[$i]['start'] < $list[$i-1]['end']){
                $this->fail('自取时段之间不能重叠');
            }
        }
        return $list;
    }

    /**
     * 自取时段 jsonb → 文字「06:00-07:30, 19:40-22:00」，页面回显用
     * @param mixed $raw
     * @return string
     */
    public static function pickupPeriodsText(mixed $raw): string
    {
        $list = is_string($raw) ? json_decode($raw,true) : $raw;
        return implode(', ',array_map(fn($p)=>((array)$p)['start'].'-'.((array)$p)['end'],is_array($list) ? $list : []));
    }

    public static function fullReduceText(mixed $tiers): string
    {
        return implode(', ',array_map(fn($t)=>self::yuan(((array)$t)['full'] ?? 0).'-'.self::yuan(((array)$t)['reduce'] ?? 0),is_array($tiers) ? $tiers : []));
    }

    /**
     * 还没有扩展记录的店铺补一行 qd_store(与代理后台一致，视为已审核)
     */
    private function syncExt(int $sid): void
    {
        $this->db->query("insert into qd_store (id,status) values ($sid,1) on conflict (id) do nothing");
    }
}
