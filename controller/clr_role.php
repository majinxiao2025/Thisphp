<?php
/**
 * 权限管理 - 角色(勾选 cls_menu 里的页面作为权限)
 * 多代理（2026-11-17）：角色按代理隔离（qd_role.agent_id）；不是 1 号代理的，只能勾本代理开放的权限（controller::agentAllows()）
 * 2026-10-22
 */
class clr_role extends controller
{
    public function __construct()
    {
        parent::__construct();
        $this->need('auth/role');
        $this->data->active = 'auth/role';
    }

    public function index()
    {
        $where = 'where '.$this->agentWhere();
        $status = get('status');
        if($status === '0' || $status === '1'){
            $where .= ' and status='.(int)$status;
        }
        $kw = is_string(get('kw')) ? trim(get('kw')) : '';
        if($kw !== ''){
            $where .= ' and name ilike '.$this->db->like($kw);
        }
        $this->data->list = $this->db->select_page('qd_role',$where,'id,name,status,perms','order by id desc');
        $this->data->query = http_build_query(array_filter(['status'=>$status,'kw'=>$kw],fn($v)=>is_string($v)&&$v!==''));
        $this->data->status = $status;
        $this->data->kw = $kw;
        $this->page_view('角色列表');
    }

    public function edit()
    {
        $id = (int)get('id');
        $row = $id ? $this->db->select_one('role',['id'=>$id,'agent_id'=>$this->agentId()],'id,name,status,perms') : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->perms = $row && is_array($row->perms) ? $row->perms : [];
        $this->data->tree = inClass('menu')->tree();
        $this->page_view($row ? '编辑角色' : '添加角色');
    }

    public function save()
    {
        $this->mustPost();
        $id = $this->int('id');
        if($id && !$this->db->select_one('role',['id'=>$id,'agent_id'=>$this->agentId()],'id')){
            $this->fail('角色不存在');
        }
        $name = $this->str('name',50);
        if($name === ''){
            $this->fail('请填写角色名称');
        }
        $posted = $_POST['perms'] ?? [];
        //只保留 cls_menu 里存在的 key
        $perms = array_values(array_filter(array_intersect(inClass('menu')->keys(),is_array($posted) ? $posted : []),fn($k)=>$this->agentAllows($k)));
        $data = ['name'=>$name,'status'=>$this->int('status') ? 1 : 0,'perms'=>$perms];
        if($id){
            $this->db->update('role',['id'=>$id,'agent_id'=>$this->agentId()],$data);
        }else{
            $data['agent_id'] = $this->agentId();
            $this->db->insert('role',$data);
        }
        $this->echo_json(['url'=>'/role'],'已保存');
    }

    public function del()
    {
        $this->mustPost();
        $id = $this->int('id');
        if(!$this->db->select_one('role',['id'=>$id,'agent_id'=>$this->agentId()],'id')){
            $this->fail('角色不存在');
        }
        if($this->db->select_one('admin',['role_id'=>$id],'id')){
            $this->fail('还有操作员在使用这个角色，不能删除');
        }
        $this->db->delete('role',['id'=>$id]);
        $this->echo_json([],'已删除');
    }
}
