<?php
/**
 * 实时监控大屏：订单、商家打印机、服务器状态，深色全屏，挂在电脑上看
 * 不在菜单里放入口，直接访问 /monitor；只有登录的超级管理员能看
 * 页面每 10 秒调 /monitor/data 取一次数据；告警只在页面上提示（标红、闪烁，可开声音）
 * CPU 使用率、网速由页面用两次取到的累计值相减算出，服务器上不用另装采集程序
 * 小程序访问来自 qd_visit（batch29）：kind 1 打开（每次冷启动进首页记一次）、2 进店，由 api 写入
 * 2026-11-14
 */
class clr_monitor extends controller
{
    //和 api 的 cls_printer::REJECT_REASON 一致
    private const REJECT_REASON = '商家未接单（小票打印失败），自动退款';

    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $this->superOnly();
        header('X-Robots-Tag: noindex, nofollow');
        $this->view('monitor/index');
    }

    public function data()
    {
        $this->superOnly();
        header('Cache-Control: no-store');
        $server = $this->server();
        $printers = $this->printers();
        $data = [
            'now'=>date('Y-m-d H:i:s'),
            'kpi'=>$this->kpi(),
            'status'=>$this->statusCount(),
            'trend'=>$this->trend(),
            'shops'=>$this->shopRank(),
            'recent'=>$this->recent(),
            'visits'=>$this->visits(),
            'visitors'=>$this->visitors(),
            'printers'=>$printers,
            'server'=>$server,
            'events'=>$this->events(),
        ];
        $data['alerts'] = $this->alerts($server,$printers);
        $this->echo_json($data);
    }

    /**
     * 只给超级管理员看：没登录跳登录页（取数据时返回 401），不是超级管理员 403
     */
    private function superOnly(): void
    {
        $admin = $this->admin();
        //全平台的数据和服务器状态，只给 1 号代理的超级管理员看（平台总后台另有一份）
        if((int)$admin->is_super !== 1 || !$this->isMain()){
            http_response_code(403);
            if($this->isAjax()){
                $this->fail('没有权限');
            }
            exit('没有权限');
        }
    }

    /**
     * 今日指标，和昨天同一时刻比（金额单位分）；gmv 成交额是今天完成的订单，paid_amount 是今天付款未取消的（算客单价）
     */
    private function kpi(): array
    {
        $y = "paid_at >= current_date - 1 and paid_at < now() - interval '1 day'";
        //成交额只算已完成的订单，按完成时间算今天（昨天付款今天送达的预约单也算）；昨天同一时刻之前完成的作对比
        $fy = "status=4 and finished_at >= current_date - 1 and finished_at < now() - interval '1 day'";
        $r = $this->db->rows("select
            count(*) filter (where paid_at >= current_date) as orders,
            count(*) filter (where $y) as orders_y,
            coalesce(sum(pay_total) filter (where status=4 and finished_at >= current_date),0) as gmv,
            coalesce(sum(pay_total) filter (where $fy),0) as gmv_y,
            coalesce(sum(pay_total) filter (where paid_at >= current_date and status<>9),0) as paid_amount,
            coalesce(sum(pay_total) filter (where $y and status<>9),0) as paid_amount_y,
            count(distinct user_id) filter (where paid_at >= current_date) as users,
            count(distinct user_id) filter (where $y) as users_y,
            count(*) filter (where paid_at >= current_date and status=9) as canceled,
            count(*) filter (where $y and status=9) as canceled_y,
            count(*) filter (where paid_at is not null and status in (1,2,3)) as active,
            count(*) filter (where status=4 and finished_at >= current_date) as finished
            from qd_order where paid_at >= current_date - 1 or status in (1,2,3) or finished_at >= current_date - 1")[0] ?? null;
        $out = [];
        foreach ((array)$r as $k=>$v){
            $out[$k] = (int)$v;
        }
        return $out;
    }

    /**
     * 今天付款的订单按状态分布
     */
    private function statusCount(): array
    {
        $rows = $this->db->rows("select status,count(*) as n from qd_order where paid_at >= current_date group by status");
        $out = [];
        foreach ($rows as $r){
            $out[(int)$r->status] = (int)$r->n;
        }
        return $out;
    }

    /**
     * 每 10 分钟的付款单数：今天、昨天、上周同一天，各 144 格
     */
    private function trend(): array
    {
        $rows = $this->db->rows("select v.d,floor(extract(epoch from o.paid_at - (current_date - v.d)::timestamptz)/600)::int as b,count(*) as n
            from qd_order o join (values (0),(1),(7)) v(d) on o.paid_at >= (current_date - v.d)::timestamptz and o.paid_at < (current_date - v.d + 1)::timestamptz
            group by 1,2");
        $out = ['today'=>array_fill(0,144,0),'yesterday'=>array_fill(0,144,0),'lastWeek'=>array_fill(0,144,0),'opens'=>array_fill(0,144,0)];
        $keys = [0=>'today',1=>'yesterday',7=>'lastWeek'];
        foreach ($rows as $r){
            $b = (int)$r->b;
            if($b >= 0 && $b < 144){
                $out[$keys[(int)$r->d]][$b] = (int)$r->n;
            }
        }
        //今天每 10 分钟小程序打开次数
        foreach ($this->db->rows("select floor(extract(epoch from created_at - current_date::timestamptz)/600)::int as b,count(*) as n
            from qd_visit where kind=1 and created_at >= current_date group by 1") as $r){
            $b = (int)$r->b;
            if($b >= 0 && $b < 144){
                $out['opens'][$b] = (int)$r->n;
            }
        }
        //今天还没到的时间不画
        $nowB = intdiv((int)date('G') * 60 + (int)date('i'),10);
        $out['today'] = array_slice($out['today'],0,$nowB + 1);
        $out['opens'] = array_slice($out['opens'],0,$nowB + 1);
        return $out;
    }

    /**
     * 今日商家排行：进店人数（小程序进菜单页的不同用户）和下单数（不含已取消），按进店人数、下单数排
     * 进店多、下单少的店一眼能看出来
     */
    private function shopRank(): array
    {
        $rows = $this->db->rows("with v as (select shop_id,count(*) as n,count(distinct user_id) filter (where user_id>0) as u
                from qd_visit where kind=2 and created_at >= current_date group by shop_id),
            o as (select shop_id,count(*) as n,sum(pay_total) as amount from qd_order where paid_at >= current_date and status<>9 group by shop_id)
            select s.name,coalesce(v.n,0) as visits,coalesce(v.u,0) as users,coalesce(o.n,0) as n,coalesce(o.amount,0) as amount
            from qd_shop s left join v on v.shop_id=s.id left join o on o.shop_id=s.id
            where coalesce(v.n,0) + coalesce(o.n,0) > 0 order by users desc,n desc,amount desc limit 10");
        return array_map(fn($r)=>['name'=>$r->name,'visits'=>(int)$r->visits,'users'=>(int)$r->users,'n'=>(int)$r->n,'amount'=>(int)$r->amount],$rows);
    }

    /**
     * 小程序访问：今日打开次数、访问人数（打开或进店的不同用户），和昨天同一时刻比；当前在线（最近 5 分钟有打开或进店的人）；今日进店次数
     */
    private function visits(): array
    {
        $y = "created_at >= current_date - 1 and created_at < now() - interval '1 day'";
        $r = $this->db->rows("select
            count(*) filter (where kind=1 and created_at >= current_date) as opens,
            count(*) filter (where kind=1 and $y) as opens_y,
            count(distinct user_id) filter (where user_id>0 and created_at >= current_date) as users,
            count(distinct user_id) filter (where user_id>0 and $y) as users_y,
            count(distinct user_id) filter (where user_id>0 and created_at >= now() - interval '5 minutes') as online,
            count(*) filter (where kind=2 and created_at >= current_date) as shop_visits
            from qd_visit where created_at >= current_date - 1")[0] ?? null;
        $out = [];
        foreach ((array)$r as $k=>$v){
            $out[$k] = (int)$v;
        }
        return $out;
    }

    /**
     * 最近的访问（打开、进店），显示是谁（填了昵称的显示昵称和头像）、进了哪家店、今天下过单没有
     */
    private function visitors(): array
    {
        $rows = $this->db->rows("select v.id,v.kind,v.user_id,to_char(v.created_at,'HH24:MI:SS') as t,u.nickname,u.avatar,s.name as shop,
            exists (select 1 from qd_order o where o.user_id=v.user_id and v.user_id>0 and o.paid_at >= current_date) as ordered
            from qd_visit v left join qd_user u on u.id=v.user_id left join qd_shop s on s.id=v.shop_id
            where v.created_at >= now() - interval '1 day' order by v.id desc limit 20");
        return array_map(fn($r)=>[
            'id'=>(int)$r->id,'kind'=>(int)$r->kind,'uid'=>(int)$r->user_id,'time'=>$r->t,
            'name'=>(string)($r->nickname ?? ''),'avatar'=>(string)($r->avatar ?? ''),'shop'=>(string)($r->shop ?? ''),
            'ordered'=>($r->ordered ?? 'f') === 't',
        ],$rows);
    }

    /**
     * 最近付款的订单
     */
    private function recent(): array
    {
        $rows = $this->db->rows("select o.id,o.serial_no,o.pay_total,o.status,o.take_type,o.delivery_time,o.refund_status,o.building_name,
            to_char(o.paid_at,'HH24:MI:SS') as t,s.name as shop from qd_order o join qd_shop s on s.id=o.shop_id
            where o.paid_at >= current_date - 1 order by o.paid_at desc limit 14");
        return array_map(fn($r)=>[
            'id'=>(int)$r->id,'serial'=>(int)$r->serial_no,'amount'=>(int)$r->pay_total,'status'=>(int)$r->status,
            'pickup'=>(int)$r->take_type === 2,'booked'=>$r->delivery_time !== 'now','refund'=>(int)$r->refund_status,
            'place'=>(string)$r->building_name,'time'=>$r->t,'shop'=>$r->shop,
        ],$rows);
    }

    /**
     * 两次取数据之间的订单动静，页面用来响提示音：接单、骑手取餐（转成配送中）、完成各几单
     * 页面把上次返回的 ts 作为 since 传回来，这次统计 (since, 现在]；第一次打开或隔了 10 分钟以上的不统计，免得一打开就响一串
     * 新付款的订单不在这里，页面按「实时订单」列表里新出现的单子响
     */
    private function events(): array
    {
        $now = $this->db->rows('select extract(epoch from now()) as ts')[0]->ts ?? time();
        $since = (float)get('since');
        $out = ['ts'=>(float)$now,'accepted'=>0,'picked'=>0,'finished'=>0];
        if($since <= 0 || $since < $now - 600 || $since > $now){
            return $out;
        }
        $t = "to_timestamp($since)";
        $r = $this->db->rows("select count(*) filter (where accepted_at > $t) as accepted,
                count(*) filter (where picked_at > $t) as picked,
                count(*) filter (where finished_at > $t and status=4) as finished
            from qd_order where accepted_at > $t or picked_at > $t or finished_at > $t")[0] ?? null;
        foreach (['accepted','picked','finished'] as $k){
            $out[$k] = (int)($r->$k ?? 0);
        }
        return $out;
    }

    /**
     * 启用中的打印机和在线状态；状态超过 5 分钟没刷新算「未知」（同 api 的 cls_qindian::printerOfflineShops()）
     */
    private function printers(): array
    {
        //status=2 是商户删除时自动停用的（clr_merchant::del()），照样列出来标成「已停用」，不算进总数、在线、离线
        $rows = $this->db->rows("select p.id,p.sn,s.name as shop,p.status,ps.online,extract(epoch from now() - ps.checked_at)::int as age
            from qd_printer p join qd_shop s on s.id=p.store_id left join qd_printer_status ps on ps.printer_id=p.id
            where p.status in (1,2) and p.brand='xinye' order by p.id");
        return array_map(function($r){
            $state = (int)$r->status === 2 ? 'disabled' : ($r->age === null || (int)$r->age > 300 ? 'unknown' : ((int)$r->online === 1 ? 'online' : 'offline'));
            return ['id'=>(int)$r->id,'sn'=>$r->sn,'shop'=>$r->shop,'state'=>$state];
        },$rows);
    }

    /**
     * 服务器状态：直接读 /proc，CPU 和网卡给累计值，页面两次相减算速率
     */
    private function server(): array
    {
        $s = ['cores'=>1,'load'=>[0,0,0],'mem'=>null,'swap'=>null,'disk'=>null,'uptime'=>0,'cpu'=>null,'net'=>null,'fpm'=>0];
        $s['cores'] = max(1,(int)preg_match_all('/^processor\s*:/m',(string)@file_get_contents('/proc/cpuinfo')));
        $load = @file_get_contents('/proc/loadavg');
        if($load){
            $s['load'] = array_map('floatval',array_slice(explode(' ',$load),0,3));
        }
        $mem = [];
        foreach (explode("\n",(string)@file_get_contents('/proc/meminfo')) as $line){
            if(preg_match('/^(\w+):\s+(\d+)/',$line,$m)){
                $mem[$m[1]] = (int)$m[2] * 1024;
            }
        }
        if(isset($mem['MemTotal'],$mem['MemAvailable'])){
            $s['mem'] = ['total'=>$mem['MemTotal'],'used'=>$mem['MemTotal'] - $mem['MemAvailable']];
            $s['swap'] = ['total'=>$mem['SwapTotal'] ?? 0,'used'=>($mem['SwapTotal'] ?? 0) - ($mem['SwapFree'] ?? 0)];
        }
        $total = @disk_total_space('/');
        $free = @disk_free_space('/');
        if($total){
            $s['disk'] = ['total'=>$total,'used'=>$total - $free];
        }
        $s['uptime'] = (int)(float)@file_get_contents('/proc/uptime');
        //cpu  user nice system idle iowait irq softirq steal
        $stat = (string)@file_get_contents('/proc/stat');
        if(preg_match('/^cpu\s+(.+)$/m',$stat,$m)){
            $v = array_map('intval',preg_split('/\s+/',trim($m[1])));
            $idle = ($v[3] ?? 0) + ($v[4] ?? 0);
            $s['cpu'] = ['total'=>array_sum(array_slice($v,0,8)),'idle'=>$idle];
        }
        $rx = $tx = 0;
        foreach (array_slice(explode("\n",(string)@file_get_contents('/proc/net/dev')),2) as $line){
            if(preg_match('/^\s*([^:]+):\s*(.+)$/',$line,$m) && trim($m[1]) !== 'lo'){
                $f = preg_split('/\s+/',trim($m[2]));
                $rx += (int)$f[0];
                $tx += (int)$f[8];
            }
        }
        $s['net'] = ['rx'=>$rx,'tx'=>$tx];
        //php-fpm 进程数（含 master）
        foreach (glob('/proc/[0-9]*/comm') ?: [] as $f){
            if(str_starts_with((string)@file_get_contents($f),'php-fpm')){
                $s['fpm']++;
            }
        }
        $db = $this->db->rows("select count(*) as n,count(*) filter (where state='active') as active,pg_database_size(current_database()) as size
            from pg_stat_activity where datname=current_database()")[0] ?? null;
        $s['db'] = ['conn'=>(int)($db->n ?? 0),'active'=>(int)($db->active ?? 0),'size'=>(int)($db->size ?? 0)];
        //打印定时任务每分钟刷新打印机在线状态，最近一次刷新的时间就是它的心跳
        $age = $this->db->rows("select extract(epoch from now() - max(checked_at))::int as age from qd_printer_status")[0]->age ?? null;
        $s['cronAge'] = $age === null ? null : (int)$age;
        $s['api'] = $this->probeApi();
        return $s;
    }

    /**
     * 访问一次顾客端接口（学校列表），看小程序能不能用、多快
     */
    private function probeApi(): array
    {
        $ch = curl_init('https://api.qindian.link/school/list');
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>4,CURLOPT_CONNECTTIMEOUT=>2]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
        $ms = (int)round(curl_getinfo($ch,CURLINFO_TOTAL_TIME) * 1000);
        $ok = $code === 200 && is_string($body) && (json_decode($body)->result ?? '') === 'success';
        return ['ok'=>$ok,'code'=>$code,'ms'=>$ms];
    }

    /**
     * 告警：level 为 critical（红，闪烁）或 warn（黄）；key 用来让页面判断是不是新出现的
     */
    private function alerts(array $server, array $printers): array
    {
        $a = [];
        $add = function(string $level, string $key, string $title, string $detail = '') use (&$a){
            $a[] = ['level'=>$level,'key'=>$key,'title'=>$title,'detail'=>$detail];
        };
        $reject = $this->db->quote(self::REJECT_REASON);

        //立即送出的单付款后没接单：10 分钟时会被自动拒单
        foreach ($this->db->rows("select o.id,o.serial_no,s.name as shop,floor(extract(epoch from now() - o.paid_at)/60)::int as m
            from qd_order o join qd_shop s on s.id=o.shop_id where o.status=1 and o.paid_at is not null and o.delivery_time='now'
            and o.paid_at < now() - interval '3 minutes' order by o.paid_at") as $r){
            $add((int)$r->m >= 6 ? 'critical' : 'warn','wait'.$r->id,"{$r->shop} #{$r->serial_no} 付款 {$r->m} 分钟未接单",'满 10 分钟会自动拒单退款，请联系商家');
        }
        //立即送出的外卖单付款超过 60 分钟还没送达
        foreach ($this->db->rows("select o.id,o.serial_no,s.name as shop,floor(extract(epoch from now() - o.paid_at)/60)::int as m,o.status
            from qd_order o join qd_shop s on s.id=o.shop_id where o.status in (2,3) and o.delivery_time='now' and o.take_type<>2
            and o.paid_at < now() - interval '60 minutes' and o.paid_at >= current_date - 1 order by o.paid_at") as $r){
            $add('warn','slow'.$r->id,"{$r->shop} #{$r->serial_no} 付款 {$r->m} 分钟还没送达",(int)$r->status === 3 ? '配送中' : '已接单，未取餐');
        }
        //自动拒单
        $n = (int)($this->db->rows("select count(*) as n from qd_order where refund_reason=$reject and canceled_at >= current_date")[0]->n ?? 0);
        if($n){
            $add('critical','reject'.date('Ymd').'-'.$n,"今天已自动拒单 $n 单",'小票没打出来，订单取消并全额退款');
        }
        //取消后 10 分钟还没退成功的
        foreach ($this->db->rows("select o.id,o.order_no,s.name as shop from qd_order o join qd_shop s on s.id=o.shop_id
            where o.status=9 and o.refund_status=1 and o.canceled_at < now() - interval '10 minutes'") as $r){
            $add('critical','refundfail'.$r->id,"{$r->shop} 订单已取消但退款未到账",'订单号 '.$r->order_no.'，请在订单管理处理');
        }
        //顾客申请退款，商家还没处理
        foreach ($this->db->rows("select o.id,o.serial_no,s.name as shop from qd_order o join qd_shop s on s.id=o.shop_id
            where o.status<>9 and o.refund_status=1") as $r){
            $add('warn','refund'.$r->id,"{$r->shop} #{$r->serial_no} 顾客申请退款待处理",'商家在商户后台同意或拒绝');
        }
        //未处理的投诉
        $n = (int)($this->db->rows("select count(*) as n from qd_complaint where status=0")[0]->n ?? 0);
        if($n){
            $add('warn','complaint'.$n,"有 $n 条投诉未处理",'售后 → 顾客投诉');
        }
        //今天打印失败的小票
        $n = (int)($this->db->rows("select count(*) as n from qd_print_job where status=9 and created_at >= current_date")[0]->n ?? 0);
        if($n){
            $add('warn','printfail'.date('Ymd').'-'.$n,"今天有 $n 张小票打印失败");
        }
        //打印机离线：店里的打印机全离线，顾客端显示休息中
        $byShop = [];
        foreach ($printers as $p){
            if($p['state'] !== 'disabled'){
                $byShop[$p['shop']][] = $p['state'];
            }
        }
        $off = array_keys(array_filter($byShop,fn($s)=>!in_array('online',$s,true)));
        if($off){
            $add('warn','offline'.md5(implode(',',$off)),count($off).' 家店打印机全部离线（显示休息中）',implode('、',$off));
        }
        //定时任务心跳
        $age = $server['cronAge'];
        if($age === null || $age > 180){
            $add('critical','cron','打印定时任务 '.($age === null ? '没有运行记录' : floor($age / 60).' 分钟没有运行'),'自动接单、打印重试、订单通知都会停；也可能是芯烨云接口查不通');
        }
        //接口
        if(!$server['api']['ok']){
            $add('critical','api','小程序接口访问失败','HTTP '.$server['api']['code'].'，'.$server['api']['ms'].'ms');
        }elseif($server['api']['ms'] > 2000){
            $add('warn','apislow','小程序接口很慢',$server['api']['ms'].'ms');
        }
        //服务器
        $loadPer = $server['load'][0] / $server['cores'];
        if($loadPer > 1.5){
            $add($loadPer > 3 ? 'critical' : 'warn','load','服务器负载高','1 分钟负载 '.$server['load'][0].'，'.$server['cores'].' 核');
        }
        foreach (['mem'=>['内存',90],'disk'=>['磁盘',85]] as $k=>[$name,$limit]){
            $x = $server[$k];
            if($x && $x['total'] > 0){
                $pct = round($x['used'] / $x['total'] * 100);
                if($pct >= $limit){
                    $add($pct >= $limit + 5 ? 'critical' : 'warn',$k,"{$name}使用 {$pct}%");
                }
            }
        }
        if($server['swap'] && $server['swap']['total'] > 0 && $server['swap']['used'] / $server['swap']['total'] > 0.5){
            $add('warn','swap','交换分区使用超过一半','内存不够用，接口会变慢');
        }
        //严重的在前
        usort($a,fn($x,$y)=>($x['level'] === 'critical' ? 0 : 1) <=> ($y['level'] === 'critical' ? 0 : 1));
        return $a;
    }
}
