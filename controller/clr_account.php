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

    /* ---------- 营业统计、账户明细（2026-11-18） ---------- */

    //时间范围：key => 名称
    private const RANGES = ['today'=>'今天','yesterday'=>'昨天','7'=>'近7天','month'=>'本月','lastmonth'=>'上月','custom'=>'自定义'];

    /**
     * 营业统计：按付款时间统计本店订单
     *  - 营业额 = 实付 - 配送费 - 已退款（和首页「今日营业额」同一个口径，配送费归配送员），取消的单不算
     *  - 退款 = 已退款的金额（含整单取消退的）
     *  - 已到账 = 已完成分账的订单商户实得（store_income，扣了平台抽成），进了余额；还没完成的单没到账
     */
    public function stat()
    {
        $this->data->back = '/account';
        [$start,$end,$r] = $this->range();
        $sid = $this->sid;
        $where = "where shop_id=$sid and paid_at is not null and paid_at >= ".$this->db->quote($start)." and paid_at < ".$this->db->quote($end).'::date + 1';
        $cols = "count(*) filter (where status<>9) as orders,
            count(*) filter (where status=9) as canceled,
            coalesce(sum(greatest(0,pay_total - delivery_fee - case when refund_status=2 then coalesce(refund_amount,0) else 0 end)) filter (where status<>9),0) as turnover,
            coalesce(sum(refund_amount) filter (where refund_status=2),0) as refund,
            coalesce(sum(store_income) filter (where is_settled=1),0) as income,
            count(*) filter (where status in (1,2,3)) as doing";
        $this->data->total = $this->db->rows("select $cols from qd_order $where")[0];
        $this->data->days = $this->db->rows("select to_char(paid_at,'YYYY-MM-DD') as day,$cols from qd_order $where group by 1 order by 1 desc");
        $this->data->start = $start;
        $this->data->end = $end;
        $this->data->r = $r;
        $this->data->ranges = self::RANGES;
        $this->page_view('营业统计');
    }

    /**
     * 账户明细：余额的每一笔变动（订单完成入账、退款扣回、提现、提现驳回退回、平台调整），按时间倒序
     */
    public function log()
    {
        $this->data->back = '/account';
        [$start,$end,$r] = $this->range('month');
        $where = "where owner_type='store' and owner_id=$this->sid and created_at >= ".$this->db->quote($start)." and created_at < ".$this->db->quote($end).'::date + 1';
        $this->data->sum = $this->db->rows("select coalesce(sum(amount) filter (where amount>0),0) as plus,coalesce(sum(amount) filter (where amount<0),0) as minus,count(*) as n from qd_account_log $where")[0];
        $this->data->list = $this->db->select_page('qd_account_log',$where,'amount,balance_after,remark,created_at','order by id desc',30);
        $this->data->balance = (string)$this->db->select_one('store',['id'=>$this->sid],'balance');
        $this->data->start = $start;
        $this->data->end = $end;
        $this->data->r = $r;
        $this->data->ranges = self::RANGES;
        $this->data->query = http_build_query(['r'=>$r] + ($r === 'custom' ? ['start'=>$start,'end'=>$end] : []));
        $this->page_view('账户明细');
    }

    /**
     * 时间范围：GET r（见 RANGES），自定义时用 start/end（Y-m-d），最长查一年
     * @return array [开始日期, 结束日期（含当天）, r]
     */
    private function range(string $default = 'today'): array
    {
        $r = is_string(get('r')) && isset(self::RANGES[get('r')]) ? get('r') : $default;
        $today = date('Y-m-d');
        [$start,$end] = match($r){
            'yesterday'=>[date('Y-m-d',strtotime('-1 day')),date('Y-m-d',strtotime('-1 day'))],
            '7'=>[date('Y-m-d',strtotime('-6 days')),$today],
            'month'=>[date('Y-m-01'),$today],
            'lastmonth'=>[date('Y-m-01',strtotime('first day of last month')),date('Y-m-t',strtotime('first day of last month'))],
            default=>[$today,$today],
        };
        if($r === 'custom'){
            $s = is_string(get('start')) ? get('start') : '';
            $e = is_string(get('end')) ? get('end') : '';
            $ok = fn($d) => ($t = DateTime::createFromFormat('!Y-m-d',$d)) && $t->format('Y-m-d') === $d;
            [$start,$end] = [$ok($s) ? $s : $today,$ok($e) ? $e : $today];
            if($start > $end){
                [$start,$end] = [$end,$start];
            }
            if((strtotime($end) - strtotime($start)) / 86400 > 366){
                $start = date('Y-m-d',strtotime($end.' -366 days'));
            }
        }
        return [$start,$end,$r];
    }
}
