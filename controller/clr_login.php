<?php
/**
 * 商户登录 / 退出：手机号 + 密码(账号由代理后台「商户后台账号」开通)
 * 2026-10-25
 */
class clr_login extends controller
{
    //15 分钟内：同一 IP 最多失败 20 次，同一手机号最多失败 5 次
    private int $failWindow = 900;
    private int $maxIpFail = 20;
    private int $maxPhoneFail = 5;

    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $this->startSession();
        if(!empty($_SESSION['shop_user_id']) || $this->restoreRemember()){
            $this->location('/');
        }
        $this->data->csrf = $this->csrf();
        $this->view();
    }

    /**
     * POST phone/password，AJAX 返回 JSON
     */
    public function submit()
    {
        $this->mustPost();
        $phone = $this->str('phone',11);
        $ipKey = 'ip_'.$this->getIp();
        $phoneKey = 'phone_'.$phone;
        if($this->failCount($ipKey) >= $this->maxIpFail || $this->failCount($phoneKey) >= $this->maxPhoneFail){
            $this->fail('登录失败次数过多，请 15 分钟后再试');
        }
        $password = $_POST['password'] ?? '';
        $password = is_string($password) ? $password : '';
        $row = preg_match('/^1\d{10}$/',$phone) ? $this->db->select_one('shop_user',['phone'=>$phone],'id,password,status') : null;
        //账号不存在也跑一次 password_verify，避免按响应时间猜账号
        $ok = password_verify($password,$row->password ?? '$2y$12$foTk/VvSCYzKKU65NHTG8.xAs/yaHLeFbYDUT0obSW1RrpXSgALtS');
        if(!$row || !$ok){
            $this->addFail($ipKey);
            $this->addFail($phoneKey);
            $this->fail('手机号或密码错误');
        }
        if((int)$row->status !== 1){
            $this->fail('账号已停用，请联系平台');
        }
        session_regenerate_id(true);
        $_SESSION['shop_user_id'] = (int)$row->id;
        $_SESSION['pwd_mark'] = $this->pwdMark($row->password);
        //记住账号（2026-11-18）：30 天内免登录，App 重启也不用再登
        if($this->int('remember')){
            $this->setRemember((int)$row->id,$row->password);
        }else{
            $this->clearRemember();
        }
        $this->db->update('shop_user',['id'=>(int)$row->id],['last_login_at'=>date('c'),'last_login_ip'=>(string)$this->getIp()]);
        $back = (string)($_SESSION['login_back'] ?? '');
        unset($_SESSION['login_back']);
        $this->echo_json(['url'=>str_starts_with($back,'/') && !str_starts_with($back,'//') ? $back : '/'],'登录成功');
    }

    public function logout()
    {
        $this->mustPost();
        $_SESSION = [];
        session_destroy();
        $this->clearRemember();
        $this->echo_json(['url'=>'/login'],'已退出');
    }

    /**
     * 失败计数存系统临时目录(不依赖 Redis)，文件名是 key 的哈希
     */
    private function failFile(string $key): string
    {
        return sys_get_temp_dir().'/sadmin_login_'.md5($key);
    }

    private function failCount(string $key): int
    {
        $file = $this->failFile($key);
        if(!is_file($file) || time() - filemtime($file) > $this->failWindow){
            return 0;
        }
        return (int)file_get_contents($file);
    }

    private function addFail(string $key): void
    {
        file_put_contents($this->failFile($key),(string)($this->failCount($key)+1),LOCK_EX);
    }
}
