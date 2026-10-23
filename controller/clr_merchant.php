<?php
/**
 * 商户：列表 / 编辑 / 账户 / 商圈 / 入驻审核 / 回收站 / 提现 / 账户明细
 * 2026-10-22
 */
class clr_merchant extends controller
{
    //列表上可以直接开关的字段
    private array $switches = ['is_open'=>'营业','is_show'=>'显示','show_sales'=>'销量显示','is_recommend'=>'推荐','is_top'=>'置顶','is_brand'=>'品牌商户','is_dinein'=>'堂食店'];
    private array $tags = ['品牌','新店','好评','活动'];
    //审核状态
    private array $statusText = [0=>'待审核',1=>'审核通过',2=>'审核未通过',3=>'已隐藏',4=>'已注销'];

    public function __construct()
    {
        parent::__construct();
        $this->data->switches = $this->switches;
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
        $f = $this->filters(['tag','is_open','circle_id','kw']);
        $where = 'where s.status=1 and s.deleted_at is null'.$this->storeWhere($f);
        $this->data->list = $this->db->select_page(
            'qd_store s left join qd_circle c on c.id=s.circle_id',$where,
            's.*,c.name as circle_name','order by s.sort desc,s.id desc'
        );
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->circles = $this->circles();
        $this->page_view('商户列表');
    }

    public function edit()
    {
        $this->need('merchant/list');
        $this->data->active = 'merchant/list';
        $id = (int)get('id');
        $row = $id ? $this->db->select_one('store',"where id=$id and deleted_at is null") : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->circles = $this->circles();
        $this->page_view($row ? '编辑商户' : '添加门店');
    }

    public function save()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $id = $this->int('id');
        if($id && !$this->db->select_one('store',"where id=$id and deleted_at is null",'id')){
            $this->fail('商户不存在');
        }
        $data = [
            'name'=>$this->str('name',100),
            'logo'=>$this->str('logo'),
            'address'=>$this->str('address'),
            'phone'=>$this->str('phone',20),
            'circle_id'=>$this->int('circle_id'),
            'salesman'=>$this->str('salesman',50),
            'cate_main'=>$this->str('cate_main',50),
            'cate_sub'=>$this->str('cate_sub',50),
            'tag'=>in_array($this->str('tag'),$this->tags,true) ? $this->str('tag') : '',
            'sales'=>max(0,$this->int('sales')),
            'hot'=>max(0,$this->int('hot')),
            'sort'=>$this->int('sort'),
            'business_name'=>$this->str('business_name',100),
            'license_img'=>$this->str('license_img'),
            'food_license_img'=>$this->str('food_license_img'),
            'health_cert_img'=>$this->str('health_cert_img'),
        ];
        foreach ($this->switches as $k=>$v){
            $data[$k] = $this->int($k) ? 1 : 0;
        }
        if($data['name'] === ''){
            $this->fail('请填写门店名称');
        }
        foreach (['logo','license_img','food_license_img','health_cert_img'] as $k){
            if($data[$k] !== '' && !preg_match('#^(https?://|/)#',$data[$k])){
                $this->fail('图片地址需以 http(s):// 或 / 开头');
            }
        }
        $end = $this->str('food_license_end',10);
        if($end !== '' && !$this->isDate($end)){
            $this->fail('餐饮许可到期日格式应为 2026-01-31');
        }
        $data['food_license_end'] = $end !== '' ? $end : null;
        $healthEnd = $this->str('health_cert_end',10);
        if($healthEnd !== '' && !$this->isDate($healthEnd)){
            $this->fail('健康证到期日格式应为 2026-01-31');
        }
        $data['health_cert_end'] = $healthEnd !== '' ? $healthEnd : null;
        if($id){
            $this->db->update('store',['id'=>$id],$data);
        }else{
            $data['status'] = 1; //后台直接添加的门店视为已审核
            if($this->db->insert('store',$data)){
                inClass('setting')->applyStoreDefault($this->db,(int)$this->db->getInsertId);
            }
        }
        $this->echo_json(['url'=>'/merchant'],'已保存');
    }

    /**
     * 列表上的开关即时保存
     */
    public function toggle()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $field = $this->str('field');
        if(!isset($this->switches[$field])){
            $this->fail('字段错误');
        }
        $n = $this->db->update('store',"where id={$this->int('id')} and deleted_at is null",[$field=>$this->int('value') ? 1 : 0]);
        $n ? $this->echo_json([],'已保存') : $this->fail('商户不存在');
    }

    /**
     * 删除 = 移入回收站
     */
    public function del()
    {
        $this->need('merchant/list');
        $this->mustPost();
        $n = $this->db->update('store',"where id={$this->int('id')} and deleted_at is null",['deleted_at'=>date('c')]);
        $n ? $this->echo_json([],'已移入回收站') : $this->fail('商户不存在');
    }

    public function storage()
    {
        $this->need('merchant/storage');
        $this->data->active = 'merchant/storage';
        $f = $this->filters(['tag','kw']);
        $this->data->list = $this->db->select_page('qd_store s','where s.deleted_at is not null'.$this->storeWhere($f),
            's.id,s.name,s.logo,s.address,s.phone,s.tag,s.deleted_at','order by s.deleted_at desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('商家回收站');
    }

    public function restore()
    {
        $this->need('merchant/storage');
        $this->mustPost();
        $this->db->update('store',"where id={$this->int('id')} and deleted_at is not null",['deleted_at'=>null]);
        $this->echo_json([],'已恢复');
    }

    /**
     * 彻底删除：有余额或有提现/明细记录的不允许删，避免账目对不上
     */
    public function destroy()
    {
        $this->need('merchant/storage');
        $this->mustPost();
        $id = $this->int('id');
        $row = $this->db->select_one('store',"where id=$id and deleted_at is not null",'id,balance');
        if(!$row){
            $this->fail('商户不在回收站');
        }
        if((float)$row->balance != 0 || $this->db->select_one('cash',"where owner_type='store' and owner_id=$id",'id')
            || $this->db->select_one('account_log',"where owner_type='store' and owner_id=$id",'id')){
            $this->fail('该商户有余额或账户记录，不能彻底删除');
        }
        $this->db->delete('store',['id'=>$id]);
        $this->echo_json([],'已彻底删除');
    }

    /**
     * 商户账户列表
     */
    public function account()
    {
        $this->need('merchant/account');
        $this->data->active = 'merchant/account';
        $f = $this->filters(['circle_id','is_split','kw']);
        $this->data->list = $this->db->select_page('qd_store s','where s.status=1 and s.deleted_at is null'.$this->storeWhere($f),
            's.id,s.name,s.balance,s.delivery_mode,s.delivery_fee,s.cash_fee_rate,s.cash_cycle_days,s.cash_min,s.deposit,s.is_split,s.split_account','order by s.id desc');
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
        $row = $this->db->select_one('store',"where id=$id and deleted_at is null",
            'id,name,balance,delivery_mode,delivery_fee,cash_fee_rate,cash_cycle_days,cash_min,deposit,is_split,split_account');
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
        $rate = $this->money('cash_fee_rate');
        if((float)$rate > 100){
            $this->fail('提现费率不能超过 100%');
        }
        $data = [
            'delivery_mode'=>$this->int('delivery_mode') === 2 ? 2 : 1,
            'delivery_fee'=>$this->money('delivery_fee'),
            'cash_fee_rate'=>$rate,
            'cash_cycle_days'=>max(0,$this->int('cash_cycle_days')),
            'cash_min'=>$this->money('cash_min'),
            'deposit'=>$this->money('deposit'),
            'is_split'=>$this->int('is_split') ? 1 : 0,
            'split_account'=>$this->str('split_account',50),
        ];
        $n = $this->db->update('store',"where id={$this->int('id')} and deleted_at is null",$data);
        $n ? $this->echo_json(['url'=>'/merchant/account'],'已保存') : $this->fail('商户不存在');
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
        $err = inClass('account')->adjust($this->db,'store',$this->int('id'),$amount,'后台调整'.($remark!==''?'：'.$remark:'').'（操作员 '.$this->admin()->username.'）');
        $err === '' ? $this->echo_json([],'已调整') : $this->fail($err);
    }

    public function circle()
    {
        $this->need('merchant/circle');
        $this->data->active = 'merchant/circle';
        $this->data->list = $this->db->select_page('qd_circle c','',
            'c.id,c.name,c.sort,(select count(*) from qd_store s where s.circle_id=c.id and s.deleted_at is null) as store_num','order by c.sort desc,c.id');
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
        $id ? $this->db->update('circle',['id'=>$id],$data) : $this->db->insert('circle',$data);
        $this->echo_json([],'已保存');
    }

    public function circle_del()
    {
        $this->need('merchant/circle');
        $this->mustPost();
        $id = $this->int('id');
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
        $f = $this->filters(['status','license','kw']);
        $where = 'where s.deleted_at is null'.$this->storeWhere($f);
        if(isset($f['status']) && ctype_digit($f['status']) && isset($this->statusText[(int)$f['status']])){
            $where .= ' and s.status='.(int)$f['status'];
        }
        $where .= match($f['license'] ?? ''){
            'ok'=>" and s.food_license_end >= current_date + 30",
            'soon'=>" and s.food_license_end >= current_date and s.food_license_end < current_date + 30",
            'expired'=>" and s.food_license_end < current_date",
            'none'=>" and s.food_license_end is null",
            default=>'',
        };
        $this->data->list = $this->db->select_page('qd_store s',$where,
            's.id,s.name,s.address,s.applicant,s.applicant_mobile,s.status,s.created_at,s.food_license_end,s.business_name,s.license_img,s.food_license_img,s.audit_remark',
            'order by s.status=0 desc,s.id desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('入驻列表');
    }

    /**
     * 审核：status 1通过 2不通过 3隐藏 4注销
     */
    public function audit()
    {
        $this->need('merchant/join');
        $this->mustPost();
        $status = $this->int('status');
        if(!in_array($status,[1,2,3,4],true)){
            $this->fail('状态错误');
        }
        $remark = $this->str('remark');
        if($status === 2 && $remark === ''){
            $this->fail('请填写不通过的原因');
        }
        $n = $this->db->update('store',"where id={$this->int('id')} and deleted_at is null",['status'=>$status,'audit_remark'=>$remark]);
        $n ? $this->echo_json([],'已更新') : $this->fail('商户不存在');
    }

    public function cash()
    {
        $this->need('merchant/cash');
        $this->data->active = 'merchant/cash';
        $this->cashList('store','qd_store','s.name');
        $this->page_view('商户提现申请','common/cash');
    }

    public function cash_handle()
    {
        $this->need('merchant/cash');
        $this->mustPost();
        $err = inClass('account')->handleCash($this->db,'store',$this->int('id'),$this->str('act') === 'pass',$this->str('remark'));
        $err === '' ? $this->echo_json([],'已处理') : $this->fail($err);
    }

    public function log()
    {
        $this->need('merchant/log');
        $this->data->active = 'merchant/log';
        $this->logList('store','qd_store','s.name');
        $this->page_view('商户账户明细','common/account_log');
    }

    /**
     * 应用 - 商户资质巡检：按营业执照/餐饮许可证/健康证的齐全与到期情况筛选
     */
    public function inspect()
    {
        $this->need('plugin/qualify');
        $this->data->active = 'plugin/qualify';
        [$where,$f] = $this->inspectWhere();
        $this->data->list = $this->db->select_page('qd_store s left join qd_circle c on c.id=s.circle_id',$where,
            's.id,s.name,s.address,s.is_open,s.is_show,s.license_img,s.business_name,s.food_license_img,s.food_license_end,s.health_cert_img,s.health_cert_end,c.name as circle_name',
            'order by s.id desc');
        $this->data->count = $this->db->select_count('store s',$where);
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->circles = $this->circles();
        $this->data->quals = $this->quals();
        $this->page_view('商户资质巡检');
    }

    /**
     * 对当前筛选结果一键关闭营业(close) / 一键隐藏(hide)
     */
    public function inspect_bulk()
    {
        $this->need('plugin/qualify');
        $this->mustPost();
        $act = $this->str('act',10);
        $set = ['close'=>['is_open'=>0],'hide'=>['is_show'=>0]][$act] ?? null;
        if(!$set){
            $this->fail('操作错误');
        }
        //筛选条件从表单里带过来，跟列表页同一套校验
        $_GET = array_intersect_key($_POST,array_flip(['circle_id','kw','scope','qual']));
        [$where] = $this->inspectWhere();
        $n = $this->db->update('store',$where,$set);
        $this->echo_json([],"已处理 $n 个商户");
    }

    /**
     * @return array [where, 筛选参数]
     */
    private function inspectWhere(): array
    {
        $f = $this->filters(['circle_id','kw','scope','qual']);
        $where = 'where s.deleted_at is null';
        if(($f['scope'] ?? 'open') !== 'all'){
            $where .= ' and s.status=1';   //默认只看审核通过的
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
            'incomplete'=>['资质不全'," and (s.license_img='' or s.food_license_img='' or s.health_cert_img='')"],
            'no_license'=>['缺营业执照'," and s.license_img=''"],
            'no_food'=>['缺餐饮许可证'," and s.food_license_img=''"],
            'no_health'=>['缺健康证'," and s.health_cert_img=''"],
            'complete'=>['资质齐全'," and s.license_img<>'' and s.food_license_img<>'' and s.health_cert_img<>''"],
            'soon'=>['许可30天内到期',' and s.food_license_end >= current_date and s.food_license_end < current_date + 30'],
            'expired'=>['许可已过期',' and s.food_license_end < current_date'],
            'no_end'=>['到期时间未设置',' and s.food_license_end is null'],
        ];
    }

    /**
     * 商户表(别名 s)的公共筛选条件
     */
    private function storeWhere(array $f): string
    {
        $w = '';
        if(isset($f['tag']) && in_array($f['tag'],$this->tags,true)){
            $w .= ' and s.tag='.$this->db->quote($f['tag']);
        }
        if(isset($f['is_open']) && in_array($f['is_open'],['0','1'],true)){
            $w .= ' and s.is_open='.(int)$f['is_open'];
        }
        if(isset($f['is_split']) && in_array($f['is_split'],['0','1'],true)){
            $w .= ' and s.is_split='.(int)$f['is_split'];
        }
        if(!empty($f['circle_id'])){
            $w .= ' and s.circle_id='.(int)$f['circle_id'];
        }
        if(isset($f['kw'])){
            $like = $this->db->like($f['kw']);
            $w .= ctype_digit($f['kw']) && strlen($f['kw']) < 10
                ? ' and (s.id='.(int)$f['kw']." or s.name ilike $like or s.phone ilike $like)"
                : " and (s.name ilike $like or s.phone ilike $like or s.applicant_mobile ilike $like)";
        }
        return $w;
    }

    private function circles(): array
    {
        return $this->db->select('circle','order by sort desc,id','id,name');
    }
}
