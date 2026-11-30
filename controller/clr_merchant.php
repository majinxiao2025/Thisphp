<?php
/**
 * 商户：列表 / 编辑 / 账户 / 商圈 / 入驻审核 / 回收站 / 提现 / 账户明细 / 资质巡检
 * 数据：qd_shop(别名 s，顾客端看得到的店铺信息，金额单位分) + qd_store(别名 x，后台扩展表，id 与 qd_shop.id 相同)
 * 2026-10-22
 * update 2026-10-23 改为 qd_shop + qd_store 扩展表
 * 多代理（2026-11-17）：只管本代理学校的商户——列表都走 storeWhere()、单条都走 row()，两处都限定 s.id in shopIds()（排除平台直签商户，2026-11-21）；
 *   批量操作、商圈（qd_circle.agent_id）、商户后台账号、提现和账户明细另外限定
 */
class clr_merchant extends controller
{
    //所有商户查询共用的 FROM
    private const FROM = 'qd_shop s left join qd_store x on x.id=s.id left join qd_circle c on c.id=x.circle_id left join qd_school sc on sc.id=s.school_id';
    //列表上可以直接开关的字段：写 qd_shop 的(顾客端看得到)
    //外卖配送（delivery_on，2026-11-30，sql/batch47）：关了顾客端照常显示，不能下外卖单（自取、堂食照常）
    private array $shopSwitches = ['is_open'=>'营业','shop_status'=>'上架','delivery_on'=>'外卖配送'];
    //写 qd_store 的(后台展示用)
    //推荐商家（is_recommend）已不用：小程序首页改为推荐菜品，在菜品管理里设置 2026-10-30
    private array $extSwitches = ['is_show'=>'显示','show_sales'=>'销量显示','is_top'=>'置顶','is_brand'=>'品牌商户','is_dinein'=>'堂食店'];
    private array $tags = ['品牌','新店','好评','活动'];
    //审核状态(qd_store.status)
    private array $statusText = [0=>'待审核',1=>'审核通过',2=>'审核未通过',3=>'已隐藏',4=>'已注销'];

    public function __construct()
    {
        parent::__construct();
        inClass('order'); //金额元/分换算用 cls_order::cents()
        //平台没给本代理开通扫码点餐：不显示「堂食店」开关，保存和切换也不会改它（2026-11-20）
        if(!$this->dineinOn()){
            unset($this->extSwitches['is_dinein']);
        }
        $this->data->switches = $this->shopSwitches + $this->extSwitches;
        $this->data->tags = $this->tags;
        $this->data->statusText = $this->statusText;
    }

    /**
     * 商户列表(审核通过、未删除)
     */
    public function index()
    {
        $this->need('merchant/list');
        $this->data->active = 'merchant/list';
        $this->syncExt();
        $f = $this->filters(['tag','is_open','circle_id','school_id','kw']);
        $where = 'where x.status=1 and x.deleted_at is null'.$this->storeWhere($f);
        $this->data->list = $this->db->select_page(self::FROM,$where,
            's.id,s.name,s.logo,s.canteen,s.floor,s.monthly_sales,s.sort,s.status as shop_status,s.is_open::int as is_open,s.delivery_on,s.delivery_fee,s.min_order,
             x.salesman,x.cate_main,x.cate_sub,x.tag,x.is_show,x.show_sales,x.is_recommend,x.is_top,x.is_brand,x.is_dinein,x.hot,
             c.name as circle_name,sc.name as school_name','order by s.sort,s.id');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->circles = $this->circles();
        $this->data->schools = $this->schools();
        $this->data->hours = $this->currentHours();
        $this->page_view('商户列表');
    }

    public function edit()
    {
        $this->need('merchant/list');
        $this->data->active = 'merchant/list';
        $id = (int)get('id');
        $row = $id ? $this->row($id) : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->circles = $this->circles();
        $this->data->schools = $this->schools();
        $this->page_view($row ? '编辑商户' : '添加门店');
    }

    public function save()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $id = $this->int('id');
        $old = $id ? $this->row($id) : null;
        if($id && !$old){
            $this->fail('商户不存在');
        }
        //qd_shop：顾客端看得到的信息
        $shop = [
            'school_id'=>$this->int('school_id'),
            'name'=>$this->str('name',50),
            'logo'=>$this->str('logo'),
            'canteen'=>$this->str('canteen',50),
            'floor'=>$this->str('floor',20),
            'tags'=>array_slice(array_values(array_filter(array_map(fn($t)=>mb_substr(trim($t),0,10),preg_split('/[,，]/',$this->str('tags',200))),fn($t)=>$t!=='')),0,10),
            'open_time'=>$this->str('open_time',5),
            'close_time'=>$this->str('close_time',5),
            //配送费只在「应用 → 骑手 → 一单多餐费」设置，启用时由数据库触发器同步到 qd_shop.delivery_fee（sql/batch20）
            'min_order'=>cls_order::cents($this->money('min_order')),
            //每份的默认餐盒费：菜品没单独设的按它收（商户后台也能改）
            'box_fee'=>max(0,cls_order::cents($this->money('box_fee'))),
            //一单前几份只收一份餐盒费，0 为不启用（batch33）
            'box_free_count'=>min(99,max(0,$this->int('box_free_count'))),
            'avg_price'=>cls_order::cents($this->money('avg_price')),
            'monthly_sales'=>max(0,$this->int('monthly_sales')),
            'sort'=>$this->int('sort'),
            'is_open'=>$this->int('is_open') ? 'true' : 'false',
            'status'=>$this->int('shop_status') ? 1 : 0,
            'delivery_on'=>$this->int('delivery_on') ? 1 : 0,
            'description'=>$this->str('description',200),
            'notice'=>$this->str('notice',500),
            'notice_on'=>$this->int('notice_on') ? 1 : 0,
            'delivery_minutes'=>min(240,max(10,$this->int('delivery_minutes') ?: 30)),
            //满减（商户承担）和是否允许到店自取（允许后商户在商户后台自己打开）
            'full_reduce'=>json_encode($this->fullReduce($this->str('full_reduce',200))),
            'pickup_allowed'=>$this->int('pickup_allowed') ? 1 : 0,
            //自取开关和自取时段（batch40，商户后台也能改）：配送时段以外，这些时段里小程序只能下自取单
            'pickup_period_on'=>$this->int('pickup_period_on') ? 1 : 0,
            'pickup_periods'=>json_encode($this->pickupPeriods($this->str('pickup_periods',100))),
            //可以预约明天（默认关闭只能约当天，商户后台也能改）
            'book_tomorrow'=>$this->int('book_tomorrow') ? 1 : 0,
        ];
        //qd_store：后台扩展信息
        $ext = [
            'address'=>$this->str('address'),
            'phone'=>$this->str('phone',20),
            'circle_id'=>$this->int('circle_id'),
            'salesman'=>$this->str('salesman',50),
            'cate_main'=>$this->str('cate_main',50),
            'cate_sub'=>$this->str('cate_sub',50),
            'tag'=>in_array($this->str('tag'),$this->tags,true) ? $this->str('tag') : '',
            'hot'=>max(0,$this->int('hot')),
            'business_name'=>$this->str('business_name',100),
            'license_img'=>$this->str('license_img'),
            'food_license_img'=>$this->str('food_license_img'),
            'health_cert_img'=>$this->str('health_cert_img'),
        ];
        foreach ($this->extSwitches as $k=>$v){
            $ext[$k] = $this->int($k) ? 1 : 0;
        }
        if($shop['name'] === ''){
            $this->fail('请填写门店名称');
        }
        if(!$this->ownSchool($shop['school_id'])){
            $this->fail('请选择所属学校');
        }
        if($ext['circle_id'] && !$this->db->select_one('circle',['id'=>$ext['circle_id'],'agent_id'=>$this->agentId()],'id')){
            $this->fail('请选择商圈');
        }
        foreach (['open_time'=>'营业开始时间','close_time'=>'营业结束时间'] as $k=>$label){
            if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$shop[$k])){
                $this->fail("{$label}应为 时:分，如 10:00");
            }
        }
        //这里设的结束时间也是商户后台能设的最晚结束时间（batch39 close_limit）；
        //表单显示的是上限，没改上限时保留商户自己改早了的结束时间
        $shop['close_limit'] = $shop['close_time'];
        if($old && $old->close_limit === $shop['close_time']){
            $shop['close_time'] = $old->close_time;
        }
        if($shop['logo'] !== '' && !preg_match('#^(https?://|/)#',$shop['logo'])){
            $this->fail('logo 地址需以 http(s):// 或 / 开头');
        }
        //小程序商家列表用的 logo 缩略图，外链图片没有缩略图(空字符串)，顾客端会用原图
        $shop['logo_thumb'] = $shop['logo'] !== '' ? inClass('thumb')->forUrl($shop['logo']) : '';
        foreach (['license_img','food_license_img','health_cert_img'] as $k){
            if($ext[$k] !== '' && !preg_match('#^(https?://|/)#',$ext[$k])){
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
        $db = $this->db;
        $db->query('BEGIN');
        if($id){
            $ok = $db->update('shop',['id'=>$id],$shop) && $this->saveExt($id,$ext);
        }else{
            $ok = $db->insert('shop',$shop) && ($id = (int)$db->getInsertId) && $db->insert('store',['id'=>$id,'status'=>1] + $ext);
        }
        if(!$ok){
            $db->query('ROLLBACK');
            $this->fail('保存失败');
        }
        $db->query('COMMIT');
        if(!$this->int('id')){
            inClass('setting')->applyStoreDefault($db,$id);
        }
        $this->echo_json(['url'=>'/merchant'],'已保存');
    }

    /**
     * 列表上的开关即时保存：营业/上架写 qd_shop，其余写 qd_store
     */
    public function toggle()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $field = $this->str('field');
        $id = $this->int('id');
        $on = $this->int('value') ? 1 : 0;
        if(!$this->row($id)){
            $this->fail('商户不存在');
        }
        if($field === 'is_open'){
            $n = $this->db->update('shop',['id'=>$id],['is_open'=>$on ? 'true' : 'false']);
        }elseif($field === 'shop_status'){
            $n = $this->db->update('shop',['id'=>$id],['status'=>$on]);
        }elseif($field === 'delivery_on'){
            $n = $this->db->update('shop',['id'=>$id],['delivery_on'=>$on]);
        }elseif(isset($this->extSwitches[$field])){
            $n = $this->saveExt($id,[$field=>$on]);
        }else{
            $this->fail('字段错误');
        }
        $n ? $this->echo_json([],'已保存') : $this->fail('保存失败');
    }

    /**
     * 一键上架 / 一键下架所有商户（POST on=1 上架、0 下架；2026-11-15）
     * 只动审核通过、不在回收站的商户（和列表页同一范围），只改顾客端上架开关 qd_shop.status，不动营业开关
     * 下架后顾客端首页、搜索都不显示这些店；已付款的订单照常处理
     */
    public function status_all()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $on = $this->int('on') ? 1 : 0;
        $n = $this->db->update('shop',"where status<>$on and id in ".$this->shopIds()." and id in (select x.id from qd_store x where x.status=1 and x.deleted_at is null)",['status'=>$on]);
        $this->echo_json([],($on ? '已上架 ' : '已下架 ').(int)$n.' 个商户');
    }

    /**
     * 一键恢复 / 停止所有商户的外卖配送（POST on=1 恢复、0 停止；2026-11-30，sql/batch47）
     * 范围同一键上架：本代理审核通过、不在回收站的商户；只改 qd_shop.delivery_on，不动上架、营业开关
     * 停止配送的店顾客端照常显示、能看菜单，不能下外卖单；到店自取、扫桌码堂食照常
     */
    public function delivery_all()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $on = $this->int('on') ? 1 : 0;
        $n = $this->db->update('shop',"where delivery_on<>$on and id in ".$this->shopIds()." and id in (select x.id from qd_store x where x.status=1 and x.deleted_at is null)",['delivery_on'=>$on]);
        $this->echo_json([],($on ? '已恢复 ' : '已停止 ').(int)$n.' 个商户的外卖配送');
    }

    /**
     * 一键开启 / 关闭所有商户的自取功能（POST on=1 开启、0 关闭；2026-11-18，2026-11-19 改为只改平台允许）
     * 范围同一键上架：本代理审核通过、不在回收站的商户；只改平台允许（pickup_allowed），不动商户自己的开关：
     * 允许了商户才能在商户后台打开「到店自取」和「自取开关」（自取时段），关闭后这两个都不生效
     */
    public function pickup_all()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $on = $this->int('on') ? 1 : 0;
        $n = $this->db->update('shop',"where pickup_allowed<>$on and id in ".$this->shopIds()
            ." and id in (select x.id from qd_store x where x.status=1 and x.deleted_at is null)",['pickup_allowed'=>$on]);
        $total = (int)($this->db->rows('select count(*) as n from qd_shop s join qd_store x on x.id=s.id where x.status=1 and x.deleted_at is null and s.pickup_allowed=1 and (s.pickup_on=1 or s.pickup_period_on=1) and s.id in '.$this->shopIds())[0]->n ?? 0);
        $this->echo_json([],($on ? '已允许 ' : '已关闭 ').(int)$n." 个商户的自取功能，现在商户自己打开了自取的共 $total 个");
    }

    /**
     * 批量设置营业时间的表单默认值：现在最多商户用的营业时间（刚批量设置过的就是那次设的），以及和它不一样的有几家
     * @return object open、close（时:分）、others
     */
    private function currentHours(): object
    {
        $rows = $this->db->rows("select to_char(s.open_time,'HH24:MI') as open,to_char(s.close_time,'HH24:MI') as close,count(*) as n
            from qd_shop s join qd_store x on x.id=s.id where x.status=1 and x.deleted_at is null and s.id in ".$this->shopIds()."
            group by 1,2 order by n desc,1,2");
        $top = $rows[0] ?? null;
        $total = array_sum(array_map(fn($r)=>(int)$r->n,$rows));
        return (object)['open'=>$top->open ?? '09:00','close'=>$top->close ?? '20:00','others'=>$top ? $total - (int)$top->n : 0];
    }

    /**
     * 批量设置所有商户的营业时间（POST open_time、close_time，时:分；2026-11-15）
     * 范围同一键上架：审核通过、不在回收站的商户；写 qd_shop 的开始/结束时间
     * 「应用 → 营业时间设置」(qd_business_time) 里单独配的多时段会覆盖 qd_shop 的时间，所以一并清掉，统一按这次设的
     */
    public function hours_all()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $open = $this->str('open_time',5);
        $close = $this->str('close_time',5);
        foreach ([$open,$close] as $t){
            if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$t)){
                $this->fail('营业时间应为 时:分，如 09:00');
            }
        }
        if($open === $close){
            $this->fail('开始和结束时间不能相同');
        }
        $ids = 'select x.id from qd_store x where x.status=1 and x.deleted_at is null and x.id in '.$this->shopIds();
        $this->db->query('BEGIN');
        //结束时间同时作为商户后台能设的最晚结束时间（batch39 close_limit）
        $n = $this->db->update('shop',"where id in ($ids)",['open_time'=>$open,'close_time'=>$close,'close_limit'=>$close]);
        $this->db->delete('business_time',"where store_id in ($ids)");
        $this->db->query('COMMIT');
        $this->echo_json([],"已把 $n 个商户的营业时间设为 $open-$close");
    }

    /**
     * 删除 = 移入回收站，同时在顾客端下架
     */
    public function del()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $id = $this->int('id');
        if(!$this->row($id)){
            $this->fail('商户不存在');
        }
        $this->saveExt($id,['deleted_at'=>date('c')]);
        $this->db->update('shop',['id'=>$id],['status'=>0]);
        //店里启用的打印机一起停用，标成 status=2「商户已删除，自动停用」（不删除打印机，恢复商户时改回启用），见 sql/batch32
        $this->db->update('printer',"where store_id=$id and status=1",['status'=>2,'updated_at'=>date('c')]);
        $this->echo_json([],'已移入回收站，并已在顾客端下架，店里的打印机已停用');
    }

    public function storage()
    {
        $this->need('merchant/storage');
        $this->data->active = 'merchant/storage';
        $f = $this->filters(['tag','kw']);
        $this->data->list = $this->db->select_page(self::FROM,'where x.deleted_at is not null'.$this->storeWhere($f),
            's.id,s.name,s.logo,x.address,x.phone,x.tag,x.deleted_at','order by x.deleted_at desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('商家回收站');
    }

    /**
     * 恢复：移出回收站；顾客端保持下架，需要到商户列表里重新上架
     */
    public function restore()
    {
        $this->need('merchant/storage');
        $this->mustPost();
        $id = $this->int('id');
        $this->mustOwn($this->ownShop($id),'商户不在回收站');
        $n = $this->db->update('store',"where id=$id and deleted_at is not null",['deleted_at'=>null]);
        if(!$n){
            $this->fail('商户不在回收站');
        }
        //删除时自动停用的打印机（status=2）改回启用；商户自己停用的（0）不动
        $this->db->update('printer',"where store_id=$id and status=2",['status'=>1,'updated_at'=>date('c')]);
        $this->echo_json([],'已恢复，打印机已重新启用，请到商户列表重新上架');
    }

    /**
     * 彻底删除：店铺下还有菜品/分类/推荐/订单，或有余额/账户记录的，都不允许删
     */
    public function destroy()
    {
        $this->need('merchant/storage');
        $this->mustPost();
        $id = $this->int('id');
        $this->mustOwn($this->ownShop($id),'商户不在回收站');
        $row = $this->db->select_one('store',"where id=$id and deleted_at is not null",'id,balance');
        if(!$row){
            $this->fail('商户不在回收站');
        }
        foreach (['dish'=>'菜品','category'=>'分类','recommend'=>'推荐位','order'=>'订单'] as $t=>$label){
            if($this->db->select_one($t,['shop_id'=>$id],'id')){
                $this->fail("该店铺下还有{$label}，不能彻底删除");
            }
        }
        if((float)$row->balance != 0 || $this->db->select_one('cash',"where owner_type='store' and owner_id=$id",'id')
            || $this->db->select_one('account_log',"where owner_type='store' and owner_id=$id",'id')){
            $this->fail('该商户有余额或账户记录，不能彻底删除');
        }
        $this->db->query('BEGIN');
        $this->db->delete('store',['id'=>$id]);
        $this->db->delete('shop',['id'=>$id]);
        $this->db->query('COMMIT');
        $this->echo_json([],'已彻底删除');
    }

    /**
     * 商户账户列表
     */
    public function account()
    {
        $this->need('merchant/account');
        $this->data->active = 'merchant/account';
        $this->syncExt();
        $f = $this->filters(['circle_id','school_id','is_split','kw']);
        $this->data->list = $this->db->select_page(self::FROM,'where x.status=1 and x.deleted_at is null'.$this->storeWhere($f),
            's.id,s.name,round(s.delivery_fee/100.0,2) as delivery_fee,x.balance,x.delivery_mode,x.cash_fee_rate,x.cash_cycle_days,x.cash_min,x.deposit,x.is_split,x.split_account','order by s.id');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->circles = $this->circles();
        $this->page_view('商户账户');
    }

    public function account_edit()
    {
        $this->need('merchant/account');
        $this->data->active = 'merchant/account';
        $id = (int)get('id');
        $this->syncExt();
        $row = $this->db->rows('select s.id,s.name,round(s.delivery_fee/100.0,2) as delivery_fee,x.balance,x.delivery_mode,x.cash_fee_rate,x.cash_cycle_days,x.cash_min,x.deposit,x.is_split,x.split_account
            from '.self::FROM." where s.id=$id and x.deleted_at is null and s.id in ".$this->shopIds())[0] ?? null;
        if(!$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->page_view('账户设置');
    }

    public function account_save()
    {
        $this->need('merchant/account');
        $this->mustPost();
        $id = $this->int('id');
        if(!$this->row($id)){
            $this->fail('商户不存在');
        }
        $rate = $this->money('cash_fee_rate');
        if((float)$rate > 100){
            $this->fail('提现费率不能超过 100%');
        }
        $this->saveExt($id,[
            'delivery_mode'=>$this->int('delivery_mode') === 2 ? 2 : 1,
            'cash_fee_rate'=>$rate,
            'cash_cycle_days'=>max(0,$this->int('cash_cycle_days')),
            'cash_min'=>$this->money('cash_min'),
            'deposit'=>$this->money('deposit'),
            'is_split'=>$this->int('is_split') ? 1 : 0,
            'split_account'=>$this->str('split_account',50),
        ]);
        $this->echo_json(['url'=>'/merchant/account'],'已保存');
    }

    /**
     * 后台手动加减余额
     */
    public function balance()
    {
        $this->need('merchant/account');
        $this->mustPost();
        $amount = $_POST['amount'] ?? '';
        if(!is_string($amount) || !preg_match('/^-?\d{1,9}(\.\d{1,2})?$/',$amount)){
            $this->fail('金额格式不正确');
        }
        $remark = $this->str('remark');
        $this->mustOwn($this->ownShop($this->int('id')),'商户不存在');
        $err = inClass('account')->adjust($this->db,'store',$this->int('id'),$amount,'后台调整'.($remark!==''?'：'.$remark:'').'（操作员 '.$this->admin()->username.'）');
        $err === '' ? $this->echo_json([],'已调整') : $this->fail($err);
    }

    public function circle()
    {
        $this->need('merchant/circle');
        $this->data->active = 'merchant/circle';
        $this->data->list = $this->db->select_page('qd_circle c','where '.$this->agentWhere('c'),
            'c.id,c.name,c.sort,(select count(*) from qd_store x where x.circle_id=c.id and x.deleted_at is null) as store_num','order by c.sort desc,c.id');
        $this->data->query = '';
        $this->page_view('商户商圈');
    }

    public function circle_save()
    {
        $this->need('merchant/circle');
        $this->mustPost();
        $id = $this->int('id');
        $data = ['name'=>$this->str('name',50),'sort'=>$this->int('sort')];
        if($data['name'] === ''){
            $this->fail('请填写商圈名称');
        }
        $id ? $this->db->update('circle',['id'=>$id,'agent_id'=>$this->agentId()],$data) : $this->db->insert('circle',$data + ['agent_id'=>$this->agentId()]);
        $this->echo_json([],'已保存');
    }

    public function circle_del()
    {
        $this->need('merchant/circle');
        $this->mustPost();
        $id = $this->int('id');
        $this->mustOwn((bool)$this->db->select_one('circle',['id'=>$id,'agent_id'=>$this->agentId()],'id'),'商圈不存在');
        if($this->db->select_one('store',"where circle_id=$id and deleted_at is null",'id')){
            $this->fail('还有商户属于这个商圈，不能删除');
        }
        $this->db->delete('circle',['id'=>$id]);
        $this->echo_json([],'已删除');
    }

    /**
     * 入驻列表：按审核状态、餐饮许可到期情况筛选
     */
    public function join()
    {
        $this->need('merchant/join');
        $this->data->active = 'merchant/join';
        $this->syncExt();
        $f = $this->filters(['status','license','kw']);
        $where = 'where x.deleted_at is null'.$this->storeWhere($f);
        if(isset($f['status']) && ctype_digit($f['status']) && isset($this->statusText[(int)$f['status']])){
            $where .= ' and x.status='.(int)$f['status'];
        }
        $where .= match($f['license'] ?? ''){
            'ok'=>" and x.food_license_end >= current_date + 30",
            'soon'=>" and x.food_license_end >= current_date and x.food_license_end < current_date + 30",
            'expired'=>" and x.food_license_end < current_date",
            'none'=>" and x.food_license_end is null",
            default=>'',
        };
        $this->data->list = $this->db->select_page(self::FROM,$where,
            's.id,s.name,x.address,x.applicant,x.applicant_mobile,x.status,x.created_at,x.food_license_end,x.business_name,x.license_img,x.food_license_img,x.audit_remark',
            'order by x.status=0 desc,s.id desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('入驻列表');
    }

    /**
     * 审核：status 1通过(顾客端上架) 2不通过 3隐藏 4注销(2/3/4 顾客端下架)
     */
    public function audit()
    {
        $this->need('merchant/join');
        $this->mustPost();
        $id = $this->int('id');
        $status = $this->int('status');
        if(!in_array($status,[1,2,3,4],true)){
            $this->fail('状态错误');
        }
        $remark = $this->str('remark');
        if($status === 2 && $remark === ''){
            $this->fail('请填写不通过的原因');
        }
        if(!$this->row($id)){
            $this->fail('商户不存在');
        }
        $this->saveExt($id,['status'=>$status,'audit_remark'=>$remark]);
        $this->db->update('shop',['id'=>$id],['status'=>$status === 1 ? 1 : 0]);
        $this->echo_json([],'已更新');
    }

    public function cash()
    {
        $this->need('merchant/cash');
        $this->data->active = 'merchant/cash';
        $this->cashList('store','qd_shop','s.name');
        $this->page_view('商户提现申请','common/cash');
    }

    public function cash_handle()
    {
        $this->need('merchant/cash');
        $this->mustPost();
        //act：pass 已线下打款、reject 驳回、alipay 用支付宝转账打款
        $this->mustOwn($this->ownCash('store',$this->int('id')),'提现申请不存在');
        if($this->str('act') === 'alipay'){
            $err = inClass('account')->payAlipay($this->db,'store',$this->int('id'));
            $err === '' ? $this->echo_json([],'已转账到对方支付宝') : $this->fail($err);
            return;
        }
        $err = inClass('account')->handleCash($this->db,'store',$this->int('id'),$this->str('act') === 'pass',$this->str('remark'));
        $err === '' ? $this->echo_json([],'已处理') : $this->fail($err);
    }

    public function log()
    {
        $this->need('merchant/log');
        $this->data->active = 'merchant/log';
        $this->logList('store','qd_shop','s.name');
        $this->page_view('商户账户明细','common/account_log');
    }

    /**
     * 应用 - 商户资质巡检：按营业执照/餐饮许可证/健康证的齐全与到期情况筛选
     */
    public function inspect()
    {
        $this->need('plugin/qualify');
        $this->data->active = 'plugin/qualify';
        $this->syncExt();
        [$where,$f] = $this->inspectWhere();
        $this->data->list = $this->db->select_page(self::FROM,$where,
            's.id,s.name,x.address,s.is_open::int as is_open,x.is_show,x.license_img,x.business_name,x.food_license_img,x.food_license_end,x.health_cert_img,x.health_cert_end,c.name as circle_name',
            'order by s.id desc');
        $this->data->count = $GLOBALS['total'] ?? 0;
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->circles = $this->circles();
        $this->data->quals = $this->quals();
        $this->page_view('商户资质巡检');
    }

    /**
     * 对当前筛选结果一键关闭营业(close，写 qd_shop) / 一键隐藏(hide，写 qd_store)
     */
    public function inspect_bulk()
    {
        $this->need('plugin/qualify');
        $this->mustPost();
        $act = $this->str('act',10);
        if(!in_array($act,['close','hide'],true)){
            $this->fail('操作错误');
        }
        //筛选条件从表单里带过来，跟列表页同一套校验
        $_GET = array_intersect_key($_POST,array_flip(['circle_id','kw','scope','qual']));
        [$where] = $this->inspectWhere();
        $ids = 'select s.id from '.self::FROM." $where";
        $n = $act === 'close'
            ? $this->db->update('shop',"where id in ($ids)",['is_open'=>'false'])
            : $this->db->update('store',"where id in ($ids)",['is_show'=>0]);
        $this->echo_json([],"已处理 $n 个商户");
    }

    /**
     * 商户后台(shop_admin)登录账号列表，?shop_id= 只看一家店
     */
    public function user()
    {
        $this->need('merchant/user');
        $this->data->active = 'merchant/user';
        $f = $this->filters(['shop_id','kw']);
        $where = 'where x.deleted_at is null and s.id in '.$this->shopIds();
        if(!empty($f['shop_id']) && ctype_digit($f['shop_id'])){
            $where .= ' and u.shop_id='.(int)$f['shop_id'];
        }
        if(isset($f['kw'])){
            $like = $this->db->like($f['kw']);
            $where .= " and (u.phone ilike $like or u.name ilike $like or s.name ilike $like)";
        }
        $this->data->list = $this->db->select_page('qd_shop_user u join qd_shop s on s.id=u.shop_id left join qd_store x on x.id=s.id',$where,
            'u.id,u.shop_id,u.phone,u.name,u.status,u.last_login_at,u.created_at,s.name as shop_name','order by u.shop_id,u.id');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->shops = $this->shopOptions();
        $this->page_view('商户后台账号');
    }

    public function user_edit()
    {
        $this->need('merchant/user');
        $this->data->active = 'merchant/user';
        $id = (int)get('id');
        $row = $id ? $this->db->select_one('shop_user',['id'=>$id],'id,shop_id,phone,name,status') : null;
        if($row && !$this->ownShop((int)$row->shop_id)){
            $row = null;
        }
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->shopId = $row ? (int)$row->shop_id : (int)get('shop_id');
        $this->data->shops = $this->shopOptions();
        $this->page_view($row ? '编辑商户后台账号' : '开通商户后台账号');
    }

    /**
     * 开通/修改账号：新开必须设密码；修改时密码留空表示不改，改了密码该账号已登录的会话会失效
     */
    public function user_save()
    {
        $this->need('merchant/user');
        $this->mustPost();
        $id = $this->int('id');
        $old = $id ? $this->db->select_one('shop_user',['id'=>$id],'shop_id') : null;
        if($id && ($old === null || !$this->ownShop((int)$old))){
            $this->fail('账号不存在');
        }
        $data = [
            'shop_id'=>$this->int('shop_id'),
            'phone'=>$this->str('phone',11),
            'name'=>$this->str('name',20),
            'status'=>$this->int('status') ? 1 : 0,
            'updated_at'=>date('c'),
        ];
        if(!$this->row($data['shop_id'])){
            $this->fail('请选择店铺');
        }
        if(!preg_match('/^1\d{10}$/',$data['phone'])){
            $this->fail('请填写 11 位手机号');
        }
        if($this->db->select_one('shop_user','where phone='.$this->db->quote($data['phone'])." and id<>$id",'id')){
            $this->fail('这个手机号已经开通过账号');
        }
        $password = $_POST['password'] ?? '';
        $password = is_string($password) ? $password : '';
        if($password !== '' || !$id){
            if(strlen($password) < 6 || strlen($password) > 72){
                $this->fail('密码 6~72 位');
            }
            $data['password'] = password_hash($password,PASSWORD_DEFAULT);
        }
        $ok = $id ? $this->db->update('shop_user',['id'=>$id],$data) : $this->db->insert('shop_user',$data);
        $ok ? $this->echo_json(['url'=>'/merchant/user?shop_id='.$data['shop_id']],'已保存') : $this->fail('保存失败');
    }

    /**
     * 账号启用/停用，停用后该账号已登录的会话下次请求即失效
     */
    public function user_toggle()
    {
        $this->need('merchant/user');
        $this->mustPost();
        if($this->str('field') !== 'status'){
            $this->fail('字段错误');
        }
        $this->mustOwn($this->ownShop((int)$this->db->select_one('shop_user',['id'=>$this->int('id')],'shop_id')),'账号不存在');
        $n = $this->db->update('shop_user',['id'=>$this->int('id')],['status'=>$this->int('value') ? 1 : 0,'updated_at'=>date('c')]);
        $n ? $this->echo_json([],'已保存') : $this->fail('账号不存在');
    }

    /**
     * 未进回收站的店铺(下拉框用)
     */
    private function shopOptions(): array
    {
        return $this->db->rows('select s.id,s.name from qd_shop s left join qd_store x on x.id=s.id where x.deleted_at is null and s.id in '.$this->shopIds().' order by s.sort,s.id');
    }

    /**
     * 一个商户(未删除)的完整信息：qd_shop + qd_store，不存在返回 null
     */
    private function row(int $id): ?object
    {
        $this->syncExt($id);
        return $this->db->rows('select s.id,s.school_id,s.name,s.logo,s.monthly_sales,s.canteen,s.floor,s.tags,
                to_char(s.open_time,\'HH24:MI\') as open_time,to_char(s.close_time,\'HH24:MI\') as close_time,to_char(s.close_limit,\'HH24:MI\') as close_limit,
                round(s.delivery_fee/100.0,2) as delivery_fee,round(s.min_order/100.0,2) as min_order,round(s.avg_price/100.0,2) as avg_price,
                round(s.box_fee/100.0,2) as box_fee,s.box_free_count,s.is_open::int as is_open,s.sort,s.status as shop_status,s.delivery_on,s.description,s.notice,s.notice_on,s.delivery_minutes,
                s.full_reduce,s.pickup_allowed,s.pickup_on,s.pickup_periods,s.pickup_period_on,s.book_tomorrow,
                x.address,x.phone,x.circle_id,x.salesman,x.cate_main,x.cate_sub,x.tag,x.is_show,x.show_sales,x.is_recommend,x.is_top,x.is_brand,x.is_dinein,x.hot,
                x.business_name,x.license_img,x.food_license_img,x.food_license_end,x.health_cert_img,x.health_cert_end
            from '.self::FROM." where s.id=$id and x.deleted_at is null and s.id in ".$this->shopIds())[0] ?? null;
    }

    /**
     * 满减文字 → 档位：「20-3, 40-8」（元）→ [{"full":2000,"reduce":300}, ...]（分），减额要小于满额，最多 5 档
     * 也接受「满20减3」的写法；格式不对的直接报错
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
            $full = cls_order::cents($m[1]);
            $reduce = cls_order::cents($m[2]);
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
     * 自取时段文字「06:00-07:30, 19:40-22:00」→ [{"start":"06:00","end":"07:30"}, ...]，按开始时间排好，最多 4 段
     * 每段开始早于结束（不跨 0 点）、互不重叠，并且在外卖配送时段（系统设置 delivery_start / delivery_end）以外；不对的直接报错
     * 与商户后台 clr_shop::pickupPeriods() 规则一致
     * @param string $text
     * @return array
     */
    private function pickupPeriods(string $text): array
    {
        $parts = array_values(array_filter(array_map('trim',preg_split('/[,，、;；\s]+/u',$text)),fn($p)=>$p!==''));
        if(count($parts) > 4){
            $this->fail('自取时段最多 4 段');
        }
        $order = inClass('setting')->get($this->db,'order');
        $w = ['start'=>(string)($order['delivery_start'] ?? ''),'end'=>(string)($order['delivery_end'] ?? '')];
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

    public static function fullReduceText(mixed $tiers): string
    {
        return implode(', ',array_map(fn($t)=>cls_order::yuan(((array)$t)['full'] ?? 0).'-'.cls_order::yuan(((array)$t)['reduce'] ?? 0),is_array($tiers) ? $tiers : []));
    }

    /**
     * 给还没有扩展记录的店铺补一行 qd_store(视为已审核)；顾客端/商家端新建的店铺也能被后台管理
     */
    private function syncExt(int $id = 0): void
    {
        $this->db->query('insert into qd_store (id,status) select id,1 from qd_shop'.($id ? " where id=$id" : '').' on conflict (id) do nothing');
    }

    /**
     * 更新扩展表(先确保有记录)
     */
    private function saveExt(int $id, array $data): int
    {
        $this->syncExt($id);
        return $this->db->update('store',['id'=>$id],$data);
    }

    /**
     * @return array [where, 筛选参数]
     */
    private function inspectWhere(): array
    {
        $f = $this->filters(['circle_id','kw','scope','qual']);
        $where = 'where x.deleted_at is null';
        if(($f['scope'] ?? 'open') !== 'all'){
            $where .= ' and x.status=1';   //默认只看审核通过的
        }
        $where .= $this->storeWhere($f);
        $where .= $this->quals()[$f['qual'] ?? ''][1] ?? '';
        return [$where,$f];
    }

    /**
     * 资质筛选项：key => [文字, 条件]
     */
    private function quals(): array
    {
        return [
            ''=>['不限',''],
            'incomplete'=>['资质不全'," and (x.license_img='' or x.food_license_img='' or x.health_cert_img='')"],
            'no_license'=>['缺营业执照'," and x.license_img=''"],
            'no_food'=>['缺餐饮许可证'," and x.food_license_img=''"],
            'no_health'=>['缺健康证'," and x.health_cert_img=''"],
            'complete'=>['资质齐全'," and x.license_img<>'' and x.food_license_img<>'' and x.health_cert_img<>''"],
            'soon'=>['许可30天内到期',' and x.food_license_end >= current_date and x.food_license_end < current_date + 30'],
            'expired'=>['许可已过期',' and x.food_license_end < current_date'],
            'no_end'=>['到期时间未设置',' and x.food_license_end is null'],
        ];
    }

    /**
     * 商户查询(FROM 常量)的公共筛选条件
     */
    private function storeWhere(array $f): string
    {
        $w = ' and s.id in '.$this->shopIds();
        if(isset($f['tag']) && in_array($f['tag'],$this->tags,true)){
            $w .= ' and x.tag='.$this->db->quote($f['tag']);
        }
        if(isset($f['is_open']) && in_array($f['is_open'],['0','1'],true)){
            $w .= ' and s.is_open='.($f['is_open'] === '1' ? 'true' : 'false');
        }
        if(isset($f['is_split']) && in_array($f['is_split'],['0','1'],true)){
            $w .= ' and x.is_split='.(int)$f['is_split'];
        }
        foreach (['circle_id'=>'x.circle_id','school_id'=>'s.school_id'] as $k=>$col){
            if(!empty($f[$k]) && ctype_digit($f[$k])){
                $w .= " and $col=".(int)$f[$k];
            }
        }
        if(isset($f['kw'])){
            $like = $this->db->like($f['kw']);
            $w .= ctype_digit($f['kw']) && strlen($f['kw']) < 10
                ? ' and (s.id='.(int)$f['kw']." or s.name ilike $like or x.phone ilike $like)"
                : " and (s.name ilike $like or x.phone ilike $like or x.applicant_mobile ilike $like or s.canteen ilike $like)";
        }
        return $w;
    }

    private function circles(): array
    {
        return $this->db->select('circle','where '.$this->agentWhere().' order by sort desc,id','id,name');
    }

    private function schools(): array
    {
        return $this->db->select('school','where '.$this->agentWhere().' order by sort,id','id,name');
    }
}
