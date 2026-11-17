<?php
/**
 * 配送员：列表 / 编辑 / 回收站 / 配送组 / 提现 / 账户明细
 * 2026-10-22
 * 多代理（2026-11-17）：配送员、配送组都带 agent_id，只看得到、只能改本代理的；手机号全平台唯一（配送端用手机号登录）
 */
class clr_deliveryer extends controller
{
    //列表上可以直接开关的权限字段
    private array $switches = ['perm_takeout'=>'外卖单','perm_errand'=>'跑腿单','perm_central'=>'集中配送','perm_scan_grab'=>'扫码抢他人单','perm_grab'=>'抢单','perm_scan_meal'=>'扫码出餐'];

    public function __construct()
    {
        parent::__construct();
        $this->data->switches = $this->switches;
    }

    public function index()
    {
        $this->need('deliveryer/list');
        $this->data->active = 'deliveryer/list';
        $f = $this->filters(['work_status','is_audit','group_id','perm_takeout','perm_errand','perm_central','kw']);
        $this->data->list = $this->db->select_page('qd_deliveryer d left join qd_deliveryer_group g on g.id=d.group_id',
            'where d.deleted_at is null'.$this->where($f),'d.*,g.name as group_name','order by d.sort desc,d.id desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->data->groups = $this->groups();
        $this->page_view('配送员列表');
    }

    public function edit()
    {
        $this->need('deliveryer/list');
        $this->data->active = 'deliveryer/list';
        $id = (int)get('id');
        $row = $id ? $this->db->select_one('deliveryer',"where id=$id and deleted_at is null and ".$this->agentWhere()) : null;
        if($id && !$row){
            $this->not404();
        }
        //密码哈希不送到页面，只告诉页面有没有设置过
        if($row){
            $row->has_password = ($row->password ?? '') !== '';
            unset($row->password);
        }
        $this->data->row = $row;
        $this->data->groups = $this->groups();
        $this->page_view($row ? '编辑配送员' : '添加配送员');
    }

    public function save()
    {
        $this->need('deliveryer/list');
        $this->mustPost();
        $id = $this->int('id');
        if($id && !$this->db->select_one('deliveryer',"where id=$id and deleted_at is null and ".$this->agentWhere(),'id')){
            $this->fail('配送员不存在');
        }
        $data = [
            'realname'=>$this->str('realname',50),
            'mobile'=>$this->str('mobile',20),
            'sex'=>in_array($this->int('sex'),[1,2],true) ? $this->int('sex') : 0,
            'age'=>min(100,max(0,$this->int('age'))),
            'group_id'=>$this->int('group_id'),
            'is_audit'=>$this->int('is_audit') ? 1 : 0,
            'work_status'=>$this->int('work_status') ? 1 : 0,
            'takeout_limit'=>max(0,$this->int('takeout_limit')),
            'errand_limit'=>max(0,$this->int('errand_limit')),
            'id_card_img'=>$this->str('id_card_img'),
            'sort'=>$this->int('sort'),
        ];
        foreach ($this->switches as $k=>$v){
            $data[$k] = $this->int($k) ? 1 : 0;
        }
        if($data['realname'] === ''){
            $this->fail('请填写配送员名称');
        }
        if($data['group_id'] && !$this->db->select_one('deliveryer_group',['id'=>$data['group_id'],'agent_id'=>$this->agentId()],'id')){
            $this->fail('请选择配送组');
        }
        if(!preg_match('/^1\d{10}$/',$data['mobile'])){
            $this->fail('手机号格式不正确');
        }
        if($data['id_card_img'] !== '' && !preg_match('#^(https?://|/)#',$data['id_card_img'])){
            $this->fail('图片地址需以 http(s):// 或 / 开头');
        }
        $dup = $this->db->select_one('deliveryer','where mobile='.$this->db->quote($data['mobile']).' and deleted_at is null','id');
        if($dup && (int)$dup !== $id){
            $this->fail('该手机号已是配送员（可能在别的代理）');
        }
        //配送端登录密码：留空不修改；改密码后配送员已登录的会话会失效(配送端核对密码指纹)
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if($password !== ''){
            if(mb_strlen($password) < 6 || mb_strlen($password) > 32){
                $this->fail('登录密码为 6-32 位');
            }
            $data['password'] = password_hash($password,PASSWORD_DEFAULT);
        }
        $id ? $this->db->update('deliveryer',['id'=>$id],$data) : $this->db->insert('deliveryer',$data + ['agent_id'=>$this->agentId()]);
        $this->echo_json(['url'=>'/deliveryer'],'已保存');
    }

    /**
     * 列表上的开关：工作状态、审核、各项权限
     */
    public function toggle()
    {
        $this->need('deliveryer/list');
        $this->mustPost();
        $field = $this->str('field');
        if(!isset($this->switches[$field]) && !in_array($field,['work_status','is_audit'],true)){
            $this->fail('字段错误');
        }
        $n = $this->db->update('deliveryer',"where id={$this->int('id')} and deleted_at is null and ".$this->agentWhere(),[$field=>$this->int('value') ? 1 : 0]);
        $n ? $this->echo_json([],'已保存') : $this->fail('配送员不存在');
    }

    public function del()
    {
        $this->need('deliveryer/list');
        $this->mustPost();
        $n = $this->db->update('deliveryer',"where id={$this->int('id')} and deleted_at is null and ".$this->agentWhere(),['deleted_at'=>date('c'),'work_status'=>0]);
        $n ? $this->echo_json([],'已移入回收站') : $this->fail('配送员不存在');
    }

    public function storage()
    {
        $this->need('deliveryer/storage');
        $this->data->active = 'deliveryer/storage';
        $f = $this->filters(['kw']);
        $this->data->list = $this->db->select_page('qd_deliveryer d','where d.deleted_at is not null'.$this->where($f),
            'd.id,d.realname,d.mobile,d.balance,d.deleted_at','order by d.deleted_at desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('配送员回收站');
    }

    public function restore()
    {
        $this->need('deliveryer/storage');
        $this->mustPost();
        $id = $this->int('id');
        $row = $this->db->select_one('deliveryer',"where id=$id and deleted_at is not null and ".$this->agentWhere(),'id,mobile');
        if(!$row){
            $this->fail('配送员不在回收站');
        }
        if($this->db->select_one('deliveryer','where mobile='.$this->db->quote($row->mobile).' and deleted_at is null','id')){
            $this->fail('已有同手机号的配送员，不能恢复');
        }
        $this->db->update('deliveryer',['id'=>$id],['deleted_at'=>null]);
        $this->echo_json([],'已恢复');
    }

    public function destroy()
    {
        $this->need('deliveryer/storage');
        $this->mustPost();
        $id = $this->int('id');
        $row = $this->db->select_one('deliveryer',"where id=$id and deleted_at is not null and ".$this->agentWhere(),'id,balance');
        if(!$row){
            $this->fail('配送员不在回收站');
        }
        if((float)$row->balance != 0 || $this->db->select_one('cash',"where owner_type='deliveryer' and owner_id=$id",'id')
            || $this->db->select_one('account_log',"where owner_type='deliveryer' and owner_id=$id",'id')){
            $this->fail('该配送员有余额或账户记录，不能彻底删除');
        }
        $this->db->delete('deliveryer',['id'=>$id]);
        $this->echo_json([],'已彻底删除');
    }

    /**
     * 后台手动加减余额
     */
    public function balance()
    {
        $this->need('deliveryer/list');
        $this->mustPost();
        $amount = $_POST['amount'] ?? '';
        if(!is_string($amount) || !preg_match('/^-?\d{1,9}(\.\d{1,2})?$/',$amount)){
            $this->fail('金额格式不正确');
        }
        $remark = $this->str('remark');
        $this->mustOwn($this->ownDeliveryer($this->int('id')),'配送员不存在');
        $err = inClass('account')->adjust($this->db,'deliveryer',$this->int('id'),$amount,'后台调整'.($remark!==''?'：'.$remark:'').'（操作员 '.$this->admin()->username.'）');
        $err === '' ? $this->echo_json([],'已调整') : $this->fail($err);
    }

    public function group()
    {
        $this->need('deliveryer/group');
        $this->data->active = 'deliveryer/group';
        $f = $this->filters(['kw']);
        $where = 'where '.$this->agentWhere('g').(isset($f['kw']) ? ' and g.name ilike '.$this->db->like($f['kw']) : '');
        $this->data->list = $this->db->select_page('qd_deliveryer_group g',$where,
            'g.id,g.name,g.sort,(select count(*) from qd_deliveryer d where d.group_id=g.id and d.deleted_at is null) as num','order by g.sort desc,g.id');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('配送组');
    }

    public function group_save()
    {
        $this->need('deliveryer/group');
        $this->mustPost();
        $id = $this->int('id');
        $data = ['name'=>$this->str('name',50),'sort'=>$this->int('sort')];
        if($data['name'] === ''){
            $this->fail('请填写分组名称');
        }
        $id ? $this->db->update('deliveryer_group',['id'=>$id,'agent_id'=>$this->agentId()],$data) : $this->db->insert('deliveryer_group',$data + ['agent_id'=>$this->agentId()]);
        $this->echo_json([],'已保存');
    }

    /**
     * 删除分组：组内配送员改为未分组
     */
    public function group_del()
    {
        $this->need('deliveryer/group');
        $this->mustPost();
        $id = $this->int('id');
        $this->mustOwn((bool)$this->db->select_one('deliveryer_group',['id'=>$id,'agent_id'=>$this->agentId()],'id'),'分组不存在');
        $this->db->update('deliveryer',['group_id'=>$id],['group_id'=>0]);
        $this->db->delete('deliveryer_group',['id'=>$id]);
        $this->echo_json([],'已删除');
    }

    public function cash()
    {
        $this->need('deliveryer/cash');
        $this->data->active = 'deliveryer/cash';
        $this->cashList('deliveryer','qd_deliveryer','s.realname');
        $this->page_view('配送员提现申请','common/cash');
    }

    public function cash_handle()
    {
        $this->need('deliveryer/cash');
        $this->mustPost();
        //act：pass 已线下打款、reject 驳回、alipay 用支付宝转账打款
        $this->mustOwn($this->ownCash('deliveryer',$this->int('id')),'提现申请不存在');
        if($this->str('act') === 'alipay'){
            $err = inClass('account')->payAlipay($this->db,'deliveryer',$this->int('id'));
            $err === '' ? $this->echo_json([],'已转账到对方支付宝') : $this->fail($err);
            return;
        }
        $err = inClass('account')->handleCash($this->db,'deliveryer',$this->int('id'),$this->str('act') === 'pass',$this->str('remark'));
        $err === '' ? $this->echo_json([],'已处理') : $this->fail($err);
    }

    public function log()
    {
        $this->need('deliveryer/log');
        $this->data->active = 'deliveryer/log';
        $this->logList('deliveryer','qd_deliveryer','s.realname');
        $this->page_view('配送员账户明细','common/account_log');
    }

    /**
     * 配送员表(别名 d)的筛选条件
     */
    private function where(array $f): string
    {
        $w = ' and '.$this->agentWhere('d');
        foreach (['work_status','is_audit','perm_takeout','perm_errand','perm_central'] as $k){
            if(isset($f[$k]) && in_array($f[$k],['0','1'],true)){
                $w .= " and d.$k=".(int)$f[$k];
            }
        }
        if(!empty($f['group_id']) && ctype_digit($f['group_id'])){
            $w .= ' and d.group_id='.(int)$f['group_id'];
        }
        if(isset($f['kw'])){
            $like = $this->db->like($f['kw']);
            $w .= " and (d.realname ilike $like or d.mobile ilike $like)";
        }
        return $w;
    }

    private function groups(): array
    {
        return $this->db->select('deliveryer_group','where '.$this->agentWhere().' order by sort desc,id','id,name');
    }
}
