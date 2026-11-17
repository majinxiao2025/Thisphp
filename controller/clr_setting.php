<?php
/**
 * 设置：账号设置 / 基础设置 / 订单相关设置 / 商户APP设置 / 消息推送 / 商户批量设置 / 配送员批量设置 / 商户默认配置
 * 设置项的字段都在 class/cls_setting.php 里声明，页面和保存都按声明走
 * 2026-10-22
 */
class clr_setting extends controller
{
    //本控制器负责的普通设置页 => 权限 key
    private array $pagePerm = ['basic'=>'setting/basic','order'=>'setting/order','store_app'=>'setting/store_app','webhook'=>'setting/webhook','alipay'=>'setting/alipay'];

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * 账号设置：改自己的姓名/手机号/密码，登录即可用
     */
    public function index()
    {
        $this->admin();
        $this->data->active = 'setting/account';
        $this->data->row = $this->db->select_one('admin',['id'=>(int)$this->admin()->id],'id,realname,mobile,username');
        $this->page_view('账号设置');
    }

    public function account_save()
    {
        $this->mustPost();
        $id = (int)$this->admin()->id;
        $data = ['realname'=>$this->str('realname',50),'mobile'=>$this->str('mobile',20)];
        if($data['mobile'] !== '' && !preg_match('/^1\d{10}$/',$data['mobile'])){
            $this->fail('手机号格式不正确');
        }
        $new = $this->str('password',200);
        if($new !== ''){
            if(strlen($new) < 8){
                $this->fail('新密码至少 8 位');
            }
            $hash = $this->db->select_one('admin',['id'=>$id],'password');
            if(!password_verify($this->str('old_password',200),(string)$hash)){
                $this->fail('当前密码不正确');
            }
            $data['password'] = password_hash($new,PASSWORD_DEFAULT);
        }
        $this->db->update('admin',['id'=>$id],$data);
        if($new !== ''){
            //改密码后换一个会话 ID
            session_regenerate_id(true);
        }
        $this->echo_json([],'已保存');
    }

    public function basic()
    {
        $this->settingPage('basic');
    }

    public function order()
    {
        $this->settingPage('order');
    }

    public function store_app()
    {
        $this->settingPage('store_app');
    }

    public function webhook()
    {
        $this->settingPage('webhook');
    }

    /**
     * 支付宝转账（提现打款）配置，见 cls_alipay
     */
    public function alipay()
    {
        $this->settingPage('alipay');
    }

    /**
     * 普通设置页统一保存，page 只认本控制器负责的页面
     */
    public function save()
    {
        $this->mustPost();
        $page = $this->str('page',30);
        if(!isset($this->pagePerm[$page])){
            $this->fail('页面错误');
        }
        $this->need($this->pagePerm[$page]);
        $this->saveSetting($page);
    }

    public function store_batch()
    {
        $this->need('setting/store_batch');
        $this->data->active = 'setting/store_batch';
        $this->batchPage('store','商户批量设置');
    }

    public function deliveryer_batch()
    {
        $this->need('setting/deliveryer_batch');
        $this->data->active = 'setting/deliveryer_batch';
        $this->batchPage('deliveryer','配送员批量设置');
    }

    /**
     * 批量同步一个分组：target_type=all|ids|circles，ids 为逗号分隔的 ID
     */
    public function batch_save()
    {
        $this->mustPost();
        $target = $this->str('target',20);
        $group = $this->str('group',30);
        if(!in_array($target,['store','deliveryer'],true)){
            $this->fail('类型错误');
        }
        $this->need($target === 'store' ? 'setting/store_batch' : 'setting/deliveryer_batch');
        $setting = inClass('setting');
        $fields = $setting->batch()[$target][$group][1] ?? null;
        if(!$fields){
            $this->fail('分组错误');
        }
        [$values,$err] = $setting->clean($fields,$_POST);
        if($err !== ''){
            $this->fail($err);
        }
        //只改本代理的商户/配送员（多代理 2026-11-17）
        $where = 'where deleted_at is null and '.($target === 'store' ? 'id in '.$this->shopIds() : $this->agentWhere());
        $type = $this->str('target_type',20);
        $ids = array_values(array_unique(array_filter(array_map('intval',preg_split('/[\s,，]+/',$this->str('ids',2000))))));
        if($type === 'ids' || $type === 'circles'){
            if(!$ids){
                $this->fail('请填写要同步的 ID');
            }
            if($type === 'circles' && $target !== 'store'){
                $this->fail('配送员不能按商圈同步');
            }
            $where .= ' and '.($type === 'ids' ? 'id' : 'circle_id').' in ('.implode(',',$ids).')';
        }elseif($type !== 'all'){
            $this->fail('请选择同步范围');
        }
        $n = $setting->apply($this->db,$target,$fields,$values,$where);
        $this->echo_json([],"已同步到 $n 个".($target === 'store' ? '商户' : '配送员'));
    }

    /**
     * 商户默认配置：新添加的门店会套用这里的值(字段与商户批量设置相同)
     */
    public function store_default()
    {
        $this->need('setting/store_default');
        $this->data->active = 'setting/store_default';
        $setting = inClass('setting');
        $this->data->groups = $setting->batch()['store'];
        $this->data->values = $setting->storeDefault($this->db);
        $this->page_view('商户默认配置');
    }

    public function store_default_save()
    {
        $this->need('setting/store_default');
        $this->mustPost();
        $setting = inClass('setting');
        $all = [];
        foreach ($setting->batch()['store'] as [$title,$fields]){
            [$values,$err] = $setting->clean($fields,$_POST);
            if($err !== ''){
                $this->fail($err);
            }
            $all += $values;
        }
        $setting->save($this->db,'store_default',$all) ? $this->echo_json([],'已保存') : $this->fail('保存失败');
    }

    private function settingPage(string $page): void
    {
        $this->need($this->pagePerm[$page]);
        $this->data->active = $this->pagePerm[$page];
        $this->renderSetting($page,'/setting/save');
    }

    private function batchPage(string $target, string $title): void
    {
        $setting = inClass('setting');
        $this->data->target = $target;
        $this->data->groups = $setting->batch()[$target];
        $this->data->defaults = $target === 'store' ? $setting->storeDefault($this->db) : [];
        $this->data->circles = $target === 'store' ? $this->db->select('circle','where '.$this->agentWhere().' order by sort desc,id','id,name') : [];
        $this->page_view($title,'setting/batch');
    }
}
