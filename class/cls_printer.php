<?php
/**
 * 订单小票打印：付款成功后给商户的每台芯烨云打印机打一张「骑手联」，打印成功即自动接单（待接单 → 已接单）
 * 原来还有「后厨联」，2026-10-30 起不再打印（总后台查看历史打印记录时仍显示后厨联）
 * 打印任务记在 qd_print_job：付款时生成并立即发给芯烨云，失败的由 tools/cron_print.php 每分钟重试
 * 打印机断网时芯烨云先缓存小票，一上线马上打印；发出后查芯烨云确认真的打出来了，才算已打印、才自动接单
 * 付款超过 GIVE_UP_MINUTES 小票还没打出来就放弃，并自动拒单：订单取消、全额原路退款，省得顾客一直等
 * 预约单（商家休息中或打印机离线时下的单）放宽到预约送达时间：商户营业前打开打印机，缓存的小票马上打出来并自动接单
 * 打印机在线状态由定时任务 refreshStatus() 每分钟查一次，记在 qd_printer_status，打印机都离线的商家显示休息中（cls_qindian）
 * 小票按 58mm 纸排版，一行 32 个半角字符（16 个汉字），放大一倍的字一行只能放一半
 * 排版标签用芯烨云的：<C> 居中、<B> 放大一倍、<HB> 加高一倍（菜名用）、<BOLD> 加粗、<QR> 二维码、<BR> 换行
 * 2026-10-25
 */
include_once __DIR__.'/cls_xpyun.php';
include_once __DIR__.'/cls_wxpay.php';

require_once __DIR__.'/cls_qindian.php'; //定时任务里也要用 cls_qindian::deliveryDay()
class cls_printer
{
    //小票种类 => 标题
    public const KINDS = ['rider'=>'骑手联'];
    //这种小票打出来就自动接单，全部打印失败就自动拒单
    private const ACCEPT_KIND = 'rider';
    //每个任务最多发送次数：发送失败（网络、芯烨云报错）时每分钟重试一次
    private const MAX_TRIES = 30;
    //付款超过这么久小票还没打出来就放弃并自动拒单，芯烨云的缓存也同时到期，不会以后再打出来
    private const GIVE_UP_MINUTES = 10;
    //放弃打印的时间（表别名 o=qd_order）：立即送出的单为付款后 GIVE_UP_MINUTES 分钟，
    //预约单为预约送达时间（delivery_at，带日期），但不早于付款后 GIVE_UP_MINUTES 分钟；立即送出的单 delivery_at 为 null，greatest 会忽略
    private const DEADLINE = "greatest(o.paid_at + interval '".self::GIVE_UP_MINUTES." minutes',o.delivery_at)";
    //自动拒单记在订单的 refund_reason 里，顾客端据此显示「商家已拒单」，总后台据此标红
    public const REJECT_REASON = '商家未接单（小票打印失败），自动退款';
    //付款后立即打印时，等打印机出单的最长秒数；没等到的由定时任务继续确认
    private const WAIT_SECONDS = 15;
    private const WIDTH = 32;
    //商户补打的小票在芯烨云缓存多久（秒）：打印机缺纸、离线时，这段时间里装好纸、上线就会打出来
    private const REPRINT_EXPIRES = 600;

    private cls_xpyun $xpyun;

    public function __construct()
    {
        $this->xpyun = new cls_xpyun();
    }

    /**
     * 给订单所在商户的每台启用中的芯烨云打印机生成骑手联打印任务
     * 只在订单从待支付变为已支付时调用一次；打印没配置好时不生成
     * @param cls_postgresql $db
     * @param int $orderId
     * @return int 生成的任务数
     */
    public function enqueue(cls_postgresql $db, int $orderId): int
    {
        if(!$this->xpyun->enabled()){
            return 0;
        }
        $pre = $db->tablePre;
        $kinds = implode(',',array_map(fn($k)=>"('$k')",array_keys(self::KINDS)));
        $res = $db->query("insert into {$pre}print_job (order_id,printer_id,kind) select o.id,p.id,k.kind from {$pre}order o "
            ."join {$pre}printer p on p.store_id=o.shop_id and p.status=1 and p.brand='xinye' cross join (values $kinds) k(kind) "
            ."where o.id=$orderId order by p.id,k.kind");
        return $res ? pg_affected_rows($res) : 0;
    }

    /**
     * 打印某个订单刚生成的任务（付款成功后立即调用），再等一会儿确认打出来，打出来了马上自动接单
     * 打印机在线时几秒就能出单；离线的小票缓存在芯烨云，上线后由定时任务确认
     * @param cls_postgresql $db
     * @param int $orderId
     */
    public function printOrder(cls_postgresql $db, int $orderId): void
    {
        if(!$this->run($db,"order_id=$orderId and status=0")){
            return;
        }
        for($waited = 0; $waited < self::WAIT_SECONDS; $waited += 3){
            sleep(3);
            if(!$this->confirm($db,"order_id=$orderId")){
                return;
            }
        }
    }

    /**
     * 顾客申请退款（见 clr_order::refund()）：给本店启用中的打印机打一张提醒，请商家到商户后台处理，印上商户后台网址和这单的二维码
     * 只打一次，失败只写日志，不重试
     * @param cls_postgresql $db
     * @param int $orderId
     * @param int $amount 申请退款金额（分）
     * @param string $reason 退款原因
     */
    public function printRefund(cls_postgresql $db, int $orderId, int $amount, string $reason): void
    {
        if(!$this->xpyun->enabled()){
            return;
        }
        $o = $this->loadOrder($db,$orderId);
        if(!$o){
            return;
        }
        $printers = $db->fetch_object($db->query("select p.sn from {$db->tablePre}printer p join {$db->tablePre}order o on o.shop_id=p.store_id "
            ."where o.id=$orderId and p.status=1 and p.brand='xinye' and p.sn<>''"));
        if(!$printers){
            return;
        }
        $url = rtrim((string)($GLOBALS['config']->shop_admin_url ?? ''),'/');
        $line = str_repeat('-',self::WIDTH).'<BR>';
        $serial = (int)$o->serial_no ? '#'.(int)$o->serial_no.' ' : '';
        $t = '<C><B>'.$serial.'顾客申请退款</B><BR></C>';
        $t .= '<C>'.self::text($o->shop_name).'<BR></C>';
        $t .= $line;
        $t .= '<BOLD>'.self::row('申请退款',self::yuan($amount)).'</BOLD><BR>';
        $t .= '原因：'.self::text($reason).'<BR>';
        $t .= $line;
        foreach ($o->items as $item){
            $t .= '<HB>'.self::row(self::text($item->name),'x'.(int)$item->count).'</HB><BR>';
        }
        $t .= $line;
        $t .= '<B>请在商家端处理</B><BR>';
        $t .= '同意后原路退回顾客，不处理顾客会一直等待<BR>';
        if($url !== ''){
            $t .= '商家端：'.$url.'<BR>';
            $t .= '<QRCODE s=8 e=L l=center>'.$url.'/order/detail?id='.$orderId.'</QRCODE><BR>';
            $t .= '<C>扫码打开这单的退款申请<BR></C>';
        }
        $t .= '<C>订单号 '.$o->order_no.'<BR></C>';
        foreach ($printers as $p){
            $res = $this->xpyun->print($p->sn,$t,1,3600,'qd-refund-'.$orderId);
            if(!$res['ok']){
                error_log("[printer] 订单 $orderId 的退款提醒小票发送失败: ".$res['msg']);
            }
        }
    }
    /**
     * 商户后台补打小票（打印机缺纸、小票弄丢时，shop_admin 的 clr_order::reprint()，2026-11-28）：
     * 给指定的打印机按骑手联的版式打一张，标明「补打」；不记 print_job、不自动接单，失败直接把原因返回给商户
     * 不检查打印机状态（mode=1），缺纸、离线时芯烨云缓存 REPRINT_EXPIRES 秒，装好纸、上线后马上打出来
     * 打印机和订单是否属于本店由调用方校验
     * @param cls_postgresql $db
     * @param int $orderId
     * @param string $sn 打印机编号
     * @return array ['ok'=>是否已发给芯烨云, 'msg'=>失败原因, 'online'=>打印机状态：0 离线 1 正常 2 异常（缺纸等），查不到为 null]
     */
    public function reprint(cls_postgresql $db, int $orderId, string $sn): array
    {
        if(!$this->xpyun->enabled()){
            return ['ok'=>false,'msg'=>'平台还没配置好云打印','online'=>null];
        }
        $o = $this->loadOrder($db,$orderId);
        if(!$o){
            return ['ok'=>false,'msg'=>'订单不存在','online'=>null];
        }
        //防重复标识精确到秒：连点两下只打一张，隔一会儿再点能再打
        $res = $this->xpyun->print($sn,$this->ticket($o,self::ACCEPT_KIND,true),1,self::REPRINT_EXPIRES,'qd-reprint-'.$orderId.'-'.$sn.'-'.time());
        if(!$res['ok']){
            error_log("[printer] 订单 $orderId 补打小票发送失败: ".$res['msg']);
            return ['ok'=>false,'msg'=>$res['msg'],'online'=>null];
        }
        return ['ok'=>true,'msg'=>'','online'=>$this->xpyun->status($sn)];
    }

    /**
     * 顾客在付款后 1 分钟内取消了已接单的订单（见 clr_order::cancel()）：给已经打出这单小票的打印机再打一张「订单已取消」，免得商家照着出餐
     * 只打一次，失败只写日志，不重试
     * @param cls_postgresql $db
     * @param int $orderId
     */
    public function printCancel(cls_postgresql $db, int $orderId): void
    {
        if(!$this->xpyun->enabled()){
            return;
        }
        $pre = $db->tablePre;
        $o = $this->loadOrder($db,$orderId);
        $printers = $db->fetch_object($db->query("select distinct p.sn from {$pre}print_job j join {$pre}printer p on p.id=j.printer_id "
            ."where j.order_id=$orderId and j.status=1 and p.status=1 and p.sn<>''"));
        if(!$o || !$printers){
            return;
        }
        $serial = (int)$o->serial_no ? '#'.(int)$o->serial_no.' ' : '';
        $t = '<C><B>'.$serial.'订单已取消</B><BR></C>';
        $t .= '<C><B>请勿出餐</B><BR></C>';
        $t .= '<C>'.self::text($o->shop_name).'<BR></C>';
        $t .= str_repeat('-',self::WIDTH).'<BR>';
        foreach ($o->items as $item){
            $t .= '<HB>'.self::row(self::text($item->name),'x'.(int)$item->count).'</HB><BR>';
        }
        $t .= str_repeat('-',self::WIDTH).'<BR>';
        $t .= '顾客付款后 1 分钟内取消，已全额退款<BR>';
        $t .= '<C>订单号 '.$o->order_no.'<BR></C>';
        foreach ($printers as $p){
            $res = $this->xpyun->print($p->sn,$t,1,300,'qd-cancel-'.$orderId);
            if(!$res['ok']){
                error_log("[printer] 订单 $orderId 的取消小票发送失败: ".$res['msg']);
            }
        }
    }
    /**
     * 定时任务：确认缓存在芯烨云的小票打出来没有，放弃太久的任务，重试发送失败的、卡住的、没来得及立即打印的
     * @param cls_postgresql $db
     * @return int 本轮发送的任务数
     */
    public function retry(cls_postgresql $db): int
    {
        $this->confirm($db,'true');
        $pre = $db->tablePre;
        $deadline = self::DEADLINE;
        //已发给芯烨云的（status=4）多等 1 分钟：芯烨云缓存正好在放弃时到期，到期前刚打出来的还能确认到
        $db->query("update {$pre}print_job j set status=9,updated_at=now(),error=case when j.status=4 then '打印机离线，超时未打印' "
            ."when j.error='' then '超时未打印' else j.error end from {$pre}order o where o.id=j.order_id "
            ."and ((j.status in (0,2,3) and $deadline < now()) "
            ."or (j.status=4 and $deadline < now() - interval '1 minute'))");
        $this->reject($db);
        $this->refund($db);
        return $this->run($db,"(status=0 and created_at < now() - interval '30 seconds')"
            //发送失败的下一轮就重发（隔开 20 秒，刚在付款时失败的不会马上又发一次）；每个任务每分钟最多发一次，最多 MAX_TRIES 次
            ." or (status=2 and updated_at < now() - interval '20 seconds')"
            ." or (status=3 and updated_at < now() - interval '5 minutes')");
    }

    /**
     * 自动拒单：还是待接单、骑手联全部打印失败的订单改为已取消，全额退款（先记为退款申请中，refund() 实际退）
     * 带 status=1 条件，商家已手动接单的不会被拒
     * @param cls_postgresql $db
     */
    private function reject(cls_postgresql $db): void
    {
        $pre = $db->tablePre;
        $orders = $db->fetch_object($db->query("update {$pre}order o set status=9,is_remind=0,canceled_at=now(),refund_status=1,"
            ."refund_amount=o.pay_total,refund_reason='".self::REJECT_REASON."' where o.status=1 and o.paid_at is not null "
            ."and exists (select 1 from {$pre}print_job j where j.order_id=o.id and j.kind='".self::ACCEPT_KIND."') "
            ."and not exists (select 1 from {$pre}print_job j where j.order_id=o.id and j.kind='".self::ACCEPT_KIND."' and j.status<>9) returning o.id,o.delivery_time,o.delivery_at"));
        foreach ($orders as $o){
            //其他还没打的小票（如上线前生成的后厨联）也不用打了
            $db->query("update {$pre}print_job set status=9,error='订单已拒单',updated_at=now() where order_id=".(int)$o->id." and status in (0,2,3,4)");
            $when = $o->delivery_time === 'now' ? '付款 '.self::GIVE_UP_MINUTES.' 分钟内' : '到预约送达时间 '.self::deliveryText($o).' 还';
            $db->insert('order_log',['order_id'=>(int)$o->id,'content'=>"小票{$when}没打出来，自动拒单并全额退款",'operator'=>'系统']);
        }
    }

    /**
     * 给自动拒单的订单原路退款；微信没受理（网络、商户余额不足等）的下一轮继续试，1 天后还没退成的留给总后台人工处理
     * 只退微信支付的单，其他支付方式保持「退款申请中」由总后台处理
     * @param cls_postgresql $db
     */
    private function refund(cls_postgresql $db): void
    {
        $wxpay = new cls_wxpay();
        if(!$wxpay->enabled()){
            return;
        }
        $orders = $db->select('order',"where status=9 and refund_status=1 and pay_type='wechat' and transaction_id<>'' "
            ."and refund_reason='".self::REJECT_REASON."' and canceled_at > now() - interval '1 day' order by id limit 20",'id,order_no,pay_total,refund_amount');
        foreach ($orders as $o){
            if(!$wxpay->refund($o->order_no,(int)$o->pay_total,(int)$o->refund_amount,'商家暂时无法接单，订单已取消')){
                continue;
            }
            if($db->update('order',"where id=".(int)$o->id." and refund_status=1",['refund_status'=>2]) === 1){
                $db->insert('order_log',['order_id'=>(int)$o->id,'content'=>'已原路退款 ¥'.self::yuan((int)$o->refund_amount),'operator'=>'系统']);
            }
        }
    }

    /**
     * 查芯烨云确认已发出（status=4）的小票打出来没有，打出来的改为已打印，骑手联自动接单
     * @param cls_postgresql $db
     * @param string $where 内部拼好的附加条件，不含用户输入
     * @return int 还没打出来的任务数
     */
    private function confirm(cls_postgresql $db, string $where): int
    {
        $jobs = $db->select('print_job',"where status=4 and ($where) order by id limit 200",'id,order_id,kind,xp_order_id');
        $waiting = 0;
        foreach ($jobs as $job){
            if($this->xpyun->printed($job->xp_order_id)){
                $this->printed($db,$job);
            }else{
                $waiting++;
            }
        }
        return $waiting;
    }

    /**
     * 小票确认打出来了：记为已打印；骑手联打出来就算商家接单（待接单 → 已接单）
     * 带 status 条件，多台打印机、立即打印和定时任务同时确认、已手动接单时都不会重复改
     * 和总后台手动接单一样记一条订单日志，操作人记为「打印机」
     * @param cls_postgresql $db
     * @param object $job
     */
    private function printed(cls_postgresql $db, object $job): void
    {
        $pre = $db->tablePre;
        $orderId = (int)$job->order_id;
        $res = $db->query("update {$pre}print_job set status=1,updated_at=now() where id=".(int)$job->id." and status=4");
        if(!$res || pg_affected_rows($res) !== 1){
            return;
        }
        $db->query("update {$pre}order set print_count=print_count+1 where id=$orderId");
        if($job->kind === self::ACCEPT_KIND){
            $res = $db->query("update {$pre}order set status=2,accepted_at=now() where id=$orderId and status=1");
            if($res && pg_affected_rows($res) === 1){
                $db->insert('order_log',['order_id'=>$orderId,'content'=>'小票已打印，自动接单','operator'=>'打印机']);
            }
        }
    }

    /**
     * 认领并发送符合条件的任务：先改成发送中（status=3）再发，立即打印和定时任务同时跑也不会重复
     * 发送成功改为已发出（status=4），等 confirm() 确认打出来
     * @param cls_postgresql $db
     * @param string $where 内部拼好的条件，不含用户输入
     * @return int 处理的任务数
     */
    private function run(cls_postgresql $db, string $where): int
    {
        if(!$this->xpyun->enabled()){
            return 0;
        }
        $pre = $db->tablePre;
        $jobs = $db->fetch_object($db->query("update {$pre}print_job set status=3,tries=tries+1,updated_at=now() where id in "
            ."(select id from {$pre}print_job where $where order by id limit 50 for update skip locked) returning id,order_id,printer_id,kind,tries"));
        foreach ($jobs as $job){
            $error = '';
            $printer = $db->select_one('printer',['id'=>(int)$job->printer_id],'sn,copies,status');
            $order = $this->loadOrder($db,(int)$job->order_id);
            if(!$printer || (int)$printer->status !== 1){
                $error = '打印机已删除或停用';
            }elseif(!$order){
                $error = '订单不存在';
            }elseif(!isset(self::KINDS[$job->kind])){
                $error = '这种小票已停用';
            }else{
                //缓存到放弃的时间点为止（预约单到预约送达时间）；防重复标识按任务，卡住重发时芯烨云不会打两张
                $expiresIn = (int)$order->deadline_ts - time();
                $res = $this->xpyun->print($printer->sn,$this->ticket($order,$job->kind),(int)$printer->copies,$expiresIn,'qd-job-'.(int)$job->id);
                if($res['ok']){
                    //error 不清空：重试成功的还能看到之前失败的原因
                    $db->update('print_job',['id'=>(int)$job->id],['status'=>4,'xp_order_id'=>mb_substr($res['id'],0,64),'updated_at'=>date('c')]);
                    continue;
                }
                $error = $res['msg'];
            }
            //打印机停用、订单不存在、小票种类已停用（如原来的后厨联）不用再试；其余失败等定时任务重试
            error_log("[printer] 任务 {$job->id}（订单 {$job->order_id}）第 {$job->tries} 次发送失败: $error");
            $final = (int)$job->tries >= self::MAX_TRIES || !$printer || !$order || (int)$printer->status !== 1 || !isset(self::KINDS[$job->kind]);
            $db->update('print_job',['id'=>(int)$job->id],['status'=>$final ? 9 : 2,'error'=>mb_substr($error,0,255),'updated_at'=>date('c')]);
        }
        return count($jobs);
    }

    /**
     * 定时任务：向芯烨云查一遍启用中的打印机是否在线，写入 qd_printer_status，商家列表据此判断是否接单
     * 查询失败的保留上次的结果，超过 5 分钟没刷新的不再采用（见 cls_qindian::printerOfflineShops()）
     * @param cls_postgresql $db
     */
    public function refreshStatus(cls_postgresql $db): void
    {
        if(!$this->xpyun->enabled()){
            return;
        }
        $pre = $db->tablePre;
        $printers = $db->select('printer',"where status=1 and brand='xinye' and sn<>''",'id,sn');
        foreach ($printers as $printer){
            $online = $this->xpyun->status($printer->sn);
            if($online === null){
                continue;
            }
            $db->query("insert into {$pre}printer_status (printer_id,online,checked_at) values (".(int)$printer->id.",$online,now()) "
                ."on conflict (printer_id) do update set online=excluded.online,checked_at=excluded.checked_at");
        }
    }

    /**
     * 打印需要的订单信息和明细
     * @param cls_postgresql $db
     * @param int $orderId
     * @return object|null
     */
    private function loadOrder(cls_postgresql $db, int $orderId): ?object
    {
        $pre = $db->tablePre;
        $order = $db->fetch_object($db->query("select o.order_no,o.serial_no,o.items_total,o.box_fee,o.delivery_fee,o.pay_total,o.building_name,o.floor,o.room,"
            ."o.take_type,o.type,o.table_no,o.reduce_amount,o.coupon_amount,"
            ."o.contact_name,o.contact_phone,o.delivery_time,o.delivery_at,o.remark,to_char(o.paid_at,'MM-DD HH24:MI') as paid_at,"
            ."extract(epoch from ".self::DEADLINE.")::bigint as deadline_ts,s.name as shop_name "
            ."from {$pre}order o join {$pre}shop s on s.id=o.shop_id where o.id=$orderId"))[0] ?? null;
        if($order){
            $order->items = $db->select('order_item',"where order_id=$orderId order by id",'name,spec,combo,price,count');
        }
        return $order;
    }

    /**
     * 预约时间：今天的只印 13:00，别的日子带上日期，如「明天 13:00」（按打印时的日期算）
     */
    private static function deliveryText(object $o): string
    {
        $day = cls_qindian::deliveryDay($o->delivery_at ?? null);
        return ($day === '' ? '' : "$day ").$o->delivery_time;
    }

    /**
     * 小票内容（骑手联），按外卖平台常见的版式从上到下：
     *   亲点 LOGO、#流水号 + 送达方式（放大）、店名、下单时间 → 备注（放大，商家最要看）→ 菜品（含规格）→ 费用和优惠、实付
     *   → 收餐地址（放大）、收餐人和打码电话 → 订单号二维码（居中）、订单号 → 「#流水号 完」
     * 到店自取的单：不印宿舍楼，放大印「到店自取 取餐号」，取餐号就是流水号
     * 堂食单（type='dinein'，顾客扫桌码下单，2026-11-20）：顶部和底部放大印「堂食 桌号」，不印配送费和收餐地址
     * 芯烨云排版：<C>…</C> 居中时 <BR> 要写在闭合标签前；<B> 放大一倍，<BOLD> 加粗；
     *   LOGO 用 <IMG></IMG>，图片要先在芯烨云开放平台【打印管理 ➜ 设备管理】里给每台打印机上传（没上传的打印机不印）；
     *   二维码用 <QRCODE l=center>，标签前不能有空格
     * @param object $o loadOrder() 的结果
     * @param string $kind KINDS 里的种类
     * @param bool $reprint 商户后台补打的（reprint()），顶部印「补打」
     * @return string
     */
    public function ticket(object $o, string $kind, bool $reprint = false): string
    {
        $line = str_repeat('-',self::WIDTH).'<BR>';
        $serial = (int)$o->serial_no ? '#'.(int)$o->serial_no : '';
        $dine = ($o->type ?? '') === 'dinein';
        $table = $dine ? '堂食 '.self::text($o->table_no ?? '') : '';
        $pickup = !$dine && (int)($o->take_type ?? 1) === 2;
        $delivery = $dine ? $table : ($pickup ? ($o->delivery_time === 'now' ? '尽快备餐' : '预约'.self::deliveryText($o).'取餐')
            : ($o->delivery_time === 'now' ? '立即送出' : '预约'.self::deliveryText($o).'送达'));
        $remark = trim((string)$o->remark);

        $t = '<C><IMG></IMG><BR></C>';
        //口号放在 LOGO 下面、最上面（2026-11-28，原来在小票末尾印「亲点 · 校园外卖」）
        $t .= '<C>外卖用亲点，幸福多一点<BR></C>';
        if($reprint){
            $t .= '<C><BOLD>** 补打 '.(new DateTimeImmutable('now',new DateTimeZone('Asia/Shanghai')))->format('m-d H:i').' **</BOLD><BR></C>';
        }
        //放大后一行只有 16 个字符宽，流水号和送达方式分两行
        if($serial !== ''){
            $t .= '<C><B>'.$serial.'</B><BR></C>';
        }
        $t .= '<C><B>'.$delivery.'</B><BR></C>';
        $t .= '<C>'.self::text($o->shop_name).' · '.($dine ? '堂食联' : self::KINDS[$kind]).'<BR></C>';
        $t .= '<C>下单时间 '.$o->paid_at.'<BR></C>';
        $t .= $line;
        if($remark !== ''){
            $t .= '<B>备注：'.self::text($remark).'</B><BR>';
            $t .= $line;
        }
        foreach ($o->items as $item){
            //菜名这行用 <HB> 加高一倍，宽度不变，一行还是 32 个字符，排版不变
            $t .= '<HB>'.self::row(self::text($item->name),'x'.(int)$item->count.'  '.self::yuan((int)$item->price * (int)$item->count)).'</HB><BR>';
            //套餐内容：菜名下面一样一行竖着排，数量是这一行的总数（每份套餐里的数量 × 套餐份数），像美团小票那样（batch34/35）
            //和菜名一样用 <HB> 加高（宽度不变）；一行正好 32 个字符宽，不能超，超了打印机会折到下一行，看起来像多了一个空行
            //前缀用半角「-」：全角符号（如「·」）在打印机上占两格，mb_strwidth 却按一格算，会算错宽度
            foreach (cls_qindian::comboItems($item->combo ?? '') as $c){
                $t .= '<HB>'.self::row('  - '.self::text($c['name']),'x'.($c['count'] * (int)$item->count)).'</HB><BR>';
            }
            //规格单独一行，前面空两格
            if(trim((string)($item->spec ?? '')) !== ''){
                $t .= '  '.self::text($item->spec).'<BR>';
            }
        }
        $t .= $line;
        $t .= self::row('商品小计',self::yuan((int)$o->items_total)).'<BR>';
        if((int)($o->box_fee ?? 0) > 0){
            $t .= self::row('餐盒费',self::yuan((int)$o->box_fee)).'<BR>';
        }
        if(!$pickup && !$dine){
            $t .= self::row('配送费',self::yuan((int)$o->delivery_fee)).'<BR>';
        }
        if((int)($o->reduce_amount ?? 0) > 0){
            $t .= self::row('满减','-'.self::yuan((int)$o->reduce_amount)).'<BR>';
        }
        if((int)($o->coupon_amount ?? 0) > 0){
            $t .= self::row('红包','-'.self::yuan((int)$o->coupon_amount)).'<BR>';
        }
        $t .= '<BOLD>'.self::row('实付',self::yuan((int)$o->pay_total)).'</BOLD><BR>';
        $t .= $line;
        if($dine){
            $t .= '<B>'.$table.'</B><BR>';
        }elseif($pickup){
            $t .= '<B>到店自取 取餐号'.$serial.'</B><BR>';
            $t .= '取餐人：'.self::text($o->contact_name).' '.self::maskPhone($o->contact_phone).'<BR>';
        }else{
            //手动填写的地点 floor 为 0，只印地点
            $t .= '<B>'.self::text($o->building_name).((int)$o->floor > 0 ? ' '.(int)$o->floor.'层 '.self::text($o->room) : '').'</B><BR>';
            $t .= '收餐人：'.self::text($o->contact_name).' '.self::maskPhone($o->contact_phone).'<BR>';
        }
        $t .= $line;
        //s 是二维码大小（0~16）：订单号 20 位数字是 21×21 的二维码，s=10 约占 58mm 纸宽的一半多
        $t .= '<QRCODE s=10 e=L l=center>'.$o->order_no.'</QRCODE><BR>';
        $t .= '<C>订单号 '.$o->order_no.'<BR></C>';
        $t .= '<C><B>'.($serial !== '' ? $serial.' ' : '').'完</B><BR></C>';
        return $t;
    }

    /**
     * 左右两端对齐的一行；左边太长时左边单独占一行（按显示宽度，汉字算 2）
     * @param string $left
     * @param string $right
     * @param int $width 一行的显示宽度
     * @return string
     */
    private static function row(string $left, string $right, int $width = self::WIDTH): string
    {
        $space = $width - mb_strwidth($left) - mb_strwidth($right);
        if($space >= 1){
            return $left.str_repeat(' ',$space).$right;
        }
        return $left.'<BR>'.str_repeat(' ',max(0,$width - mb_strwidth($right))).$right;
    }

    /**
     * 用户填写的文字：去掉尖括号，避免被当成打印机排版标签
     * @param mixed $s
     * @return string
     */
    private static function text(mixed $s): string
    {
        return str_replace(['<','>'],['＜','＞'],(string)$s);
    }

    /**
     * 手机号中间 4 位打码：13800000000 → 138****0000
     * @param mixed $phone
     * @return string
     */
    private static function maskPhone(mixed $phone): string
    {
        $phone = (string)$phone;
        return preg_match('/^\d{11}$/',$phone) ? substr($phone,0,3).'****'.substr($phone,-4) : '***';
    }

    /**
     * 分 → 元（如 1230 → 12.30）
     * @param int $fen
     * @return string
     */
    private static function yuan(int $fen): string
    {
        return number_format($fen / 100,2,'.','');
    }
}
