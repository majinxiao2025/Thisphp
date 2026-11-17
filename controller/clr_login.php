<?php
/**
 * 后台登录 / 退出
 * 2026-10-22
 */
class clr_login extends controller
{
    //同一 IP 15 分钟内最多失败 10 次
    private int $maxFail = 10;
    private int $failWindow = 900;

    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $this->startSession();
        if(!empty($_SESSION['admin_id'])){
            $this->location('/');
        }
        $this->data->csrf = $this->csrf();
        $this->view();
    }

    /**
     * POST username/password，AJAX 返回 JSON
     */
    public function submit()
    {
        $this->mustPost();
        if($this->failCount() >= $this->maxFail){
            $this->fail('登录失败次数过多，请 15 分钟后再试');
        }
        $username = $this->str('username',50);
        $password = $this->str('password',200);
        $row = $username !== '' ? $this->db->select_one('admin',['username'=>$username],'id,password,status') : null;
        //账号不存在也跑一次 password_verify，避免按响应时间猜账号
        $ok = password_verify($password,$row->password ?? '$2y$12$foTk/VvSCYzKKU65NHTG8.xAs/yaHLeFbYDUT0obSW1RrpXSgALtS');
        if(!$row || !$ok){
            $this->addFail();
            $this->fail('账号或密码错误');
        }
        if((int)$row->status !== 1){
            $this->fail('账号已被禁用');
        }
        //代理被平台停用后，它的账号都不能登录（多代理 2026-11-17）
        if((int)$this->db->select_one('agent',['id'=>(int)($this->db->select_one('admin',['id'=>(int)$row->id],'agent_id') ?? 0)],'status') !== 1){
            $this->fail('所属代理已停用，请联系平台');
        }
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$row->id;
        $this->db->update('admin',['id'=>(int)$row->id],['last_login_at'=>date('c'),'last_login_ip'=>(string)$this->getIp()]);
        $this->echo_json(['url'=>'/'],'登录成功');
    }

    public function logout()
    {
        $this->mustPost();
        $_SESSION = [];
        session_destroy();
        $this->echo_json(['url'=>'/login'],'已退出');
    }

    /**
     * 失败计数存系统临时目录(不依赖 Redis)，文件名是 IP 的哈希
     */
    private function failFile(): string
    {
        return sys_get_temp_dir().'/gadmin_login_'.md5((string)$this->getIp());
    }

    private function failCount(): int
    {
        $file = $this->failFile();
        if(!is_file($file) || time() - filemtime($file) > $this->failWindow){
            return 0;
        }
        return (int)file_get_contents($file);
    }

    private function addFail(): void
    {
        file_put_contents($this->failFile(),(string)($this->failCount()+1),LOCK_EX);
    }
}
