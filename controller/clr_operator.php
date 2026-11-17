<?php
/**
 * 权限管理 - 操作员
 * 超级管理员只能用 tools/create_admin.php 或平台总后台创建，这里只管按角色授权的操作员
 * 多代理（2026-11-17）：只看得到、只能改本代理的操作员（qd_admin.agent_id），新建的归本代理，角色只能选本代理的
 * 2026-10-22
 */
class clr_operator extends controller
{
    public function __construct()
    {
        parent::__construct();
        $this->need('auth/operator');
        $this->data->active = 'auth/operator';
    }

    public function index()
    {
        $where = 'where '.$this->agentWhere('a');
        $status = get('status');
        if($status === '0' || $status === '1'){
            $where .= ' and a.status='.(int)$status;
        }
        $kw = is_string(get('kw')) ? trim(get('kw')) : '';
        if($kw !== ''){
            $like = $this->db->like($kw);
            $where .= " and (a.realname ilike $like or a.username ilike $like or a.mobile ilike $like)";
        }
        $this->data->list = $this->db->select_page(
            'qd_admin a left join qd_role r on r.id=a.role_id',$where,
            'a.id,a.realname,a.mobile,a.username,a.status,a.is_super,a.last_login_at,r.name as role_name','order by a.id desc'
        );
        $this->data->query = http_build_query(array_filter(['status'=>$status,'kw'=>$kw],fn($v)=>$v!==null&&$v!==''));
        $this->data->status = $status;
        $this->data->kw = $kw;
        $this->page_view('操作员列表');
    }

    public function edit()
    {
        $id = (int)get('id');
        $row = $id ? $this->db->select_one('admin',['id'=>$id,'agent_id'=>$this->agentId()],'id,role_id,realname,mobile,username,status,is_super') : null;
        if($id && !$row){
            $this->not404();
        }
        $this->guardSuper($row);
        $this->data->row = $row;
        $this->data->roles = $this->db->select('role','where status=1 and '.$this->agentWhere().' order by id','id,name');
        $this->page_view($row ? '编辑操作员' : '添加操作员');
    }

    public function save()
    {
        $this->mustPost();
        $id = $this->int('id');
        $row = $id ? $this->db->select_one('admin',['id'=>$id,'agent_id'=>$this->agentId()],'id,is_super') : null;
        if($id && !$row){
            $this->fail('操作员不存在');
        }
        $this->guardSuper($row);
        $data = [
            'realname'=>$this->str('realname',50),
            'mobile'=>$this->str('mobile',20),
            'username'=>$this->str('username',50),
            'role_id'=>$this->int('role_id'),
            'status'=>$this->int('status') ? 1 : 0,
        ];
        $password = $this->str('password',200);
        if(!preg_match('/^[a-zA-Z0-9_]{3,50}$/',$data['username'])){
            $this->fail('登录账号为 3-50 位字母、数字或下划线');
        }
        if($data['mobile'] !== '' && !preg_match('/^1\d{10}$/',$data['mobile'])){
            $this->fail('手机号格式不正确');
        }
        $isSuper = $row && (int)$row->is_super === 1;
        if(!$isSuper && !$this->db->select_one('role',['id'=>$data['role_id'],'agent_id'=>$this->agentId()],'id')){
            $this->fail('请选择角色');
        }
        if((!$id || $password !== '') && strlen($password) < 8){
            $this->fail('密码至少 8 位');
        }
        $dup = $this->db->select_one('admin',['username'=>$data['username']],'id');
        if($dup && (int)$dup !== $id){
            $this->fail('登录账号已存在');
        }
        if($id === (int)$this->admin()->id && !$data['status']){
            $this->fail('不能禁用自己');
        }
        if($password !== ''){
            $data['password'] = password_hash($password,PASSWORD_DEFAULT);
        }
        if($id){
            //超级管理员的角色字段没有意义，保持原样
            if($isSuper)unset($data['role_id']);
            $this->db->update('admin',['id'=>$id],$data);
        }else{
            $data['agent_id'] = $this->agentId();
            $this->db->insert('admin',$data);
        }
        $this->echo_json(['url'=>'/operator'],'已保存');
    }

    public function del()
    {
        $this->mustPost();
        $id = $this->int('id');
        if($id === (int)$this->admin()->id){
            $this->fail('不能删除自己');
        }
        $row = $this->db->select_one('admin',['id'=>$id,'agent_id'=>$this->agentId()],'id,is_super');
        if(!$row){
            $this->fail('操作员不存在');
        }
        if((int)$row->is_super === 1){
            $this->fail('超级管理员不能在这里删除');
        }
        $this->db->delete('admin',['id'=>$id]);
        $this->echo_json([],'已删除');
    }

    /**
     * 非超级管理员不能查看/修改超级管理员
     */
    private function guardSuper(?object $row): void
    {
        if($row && (int)$row->is_super === 1 && (int)$this->admin()->is_super !== 1){
            $this->isAjax() ? $this->fail('没有权限') : $this->not404();
        }
    }
}
