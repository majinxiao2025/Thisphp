<?php
/**
 * 我的：账号信息、修改密码、退出
 * 2026-10-25
 */
class clr_account extends controller
{
    public function __construct()
    {
        parent::__construct();
        $this->user();
        $this->data->tab = 'account';
    }

    public function index()
    {
        $this->page_view('我的');
    }

    /**
     * 修改密码：要输入原密码；改完后其他设备上的登录失效，当前会话更新指纹继续登录
     */
    public function password()
    {
        $this->mustPost();
        $old = $_POST['old_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        if(!is_string($old) || !is_string($new)){
            $this->fail('参数错误');
        }
        $id = (int)$this->data->user->id;
        $hash = (string)$this->db->select_one('shop_user',['id'=>$id],'password');
        if(!password_verify($old,$hash)){
            $this->fail('原密码不对');
        }
        if(strlen($new) < 6 || strlen($new) > 72){
            $this->fail('新密码 6~72 位');
        }
        if($new !== ($_POST['new_password2'] ?? null)){
            $this->fail('两次输入的新密码不一样');
        }
        $hash = password_hash($new,PASSWORD_DEFAULT);
        $this->db->update('shop_user',['id'=>$id],['password'=>$hash,'updated_at'=>date('c')]);
        $_SESSION['pwd_mark'] = $this->pwdMark($hash);
        $this->echo_json(['url'=>'/account'],'密码已修改');
    }
}
