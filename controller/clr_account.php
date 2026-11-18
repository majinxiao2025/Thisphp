<?php
/**
 * 我的：账号信息、余额和提现到支付宝、修改密码、退出
 * 2026-10-25
 * update 2026-11-02 余额、支付宝收款账户、申请提现
 */
class clr_account extends controller
{
    private int $sid;

    public function __construct()
    {
        parent::__construct();
        $this->sid = $this->user()->shop->id;
        $this->data->tab = 'account';
    }

    public function index()
    {
        $this->data->store = $this->db->select_one('store',['id'=>$this->sid],'balance,alipay_account,alipay_name,cash_min,cash_fee_rate');
        $this->data->cashes = $this->db->select('cash',"where owner_type='store' and owner_id=$this->sid order by id desc limit 10",'amount,fee,status,remark,transfer_error,created_at');
        $this->page_view('我的');
    }

    /**
     * 修改密码：要输入原密码；改完后其他设备上的登录、记住账号、商户 App 提醒都失效，当前会话更新指纹继续登录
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
        //本机勾过记住账号的换发新 cookie；其他设备的登录、记住账号、商户 App 的新订单提醒都随旧密码失效（2026-11-18）
        if(!empty($_COOKIE['SADMIN_R'])){
            $this->setRemember($id,$hash);
        }
        $this->echo_json(['url'=>'/account'],'密码已修改，其他手机上的登录和新订单提醒已失效');
    }

    /**
     * 支付宝收款账户：提现时打到这个支付宝（账号可以是手机号或邮箱，姓名要和支付宝实名一致）
     */
    public function alipay_save()
    {
        $this->mustPost();
        $account = trim((string)($_POST['alipay_account'] ?? ''));
        $name = trim((string)($_POST['alipay_name'] ?? ''));
        if(!preg_match('/^(1\d{10}|[^@\s]{1,40}@[^@\s]{1,30}\.[a-z]{2,10})$/i',$account)){
            $this->fail('请填写支付宝账号（手机号或邮箱）');
        }
        if($name === '' || mb_strlen($name) > 30){
            $this->fail('请填写支付宝实名认证的真实姓名');
        }
        $this->db->update('store',['id'=>$this->sid],['alipay_account'=>$account,'alipay_name'=>$name]);
        $this->echo_json(['url'=>'/account'],'已保存');
    }

    /**
     * 申请提现到支付宝：规则（最低金额、手续费、周期）按代理后台的提现设置，见 global_admin 的 cls_account::applyAlipayCash()
     */
    public function cash()
    {
        $this->mustPost();
        require_once $this->config->admin_dir.'/class/cls_account.php';
        $err = (new cls_account())->applyAlipayCash($this->db,'store',$this->sid,trim((string)($_POST['amount'] ?? '')));
        $err === '' ? $this->echo_json(['url'=>'/account'],'已提交提现申请') : $this->fail($err);
    }
}
