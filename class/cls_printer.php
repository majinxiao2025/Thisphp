<?php
/**
 * 订单小票打印：付款成功后给商户的每台芯烨云打印机各打「后厨联」「骑手联」
 * 打印任务记在 qd_print_job：付款时生成并立即打印，失败的由 tools/cron_print.php 每分钟重试
 * 小票按 58mm 纸排版，一行 32 个半角字符（16 个汉字），放大一倍的字一行只能放一半
 * 排版标签用芯烨云的：<C> 居中、<B> 放大一倍、<BOLD> 加粗、<QR> 二维码、<BR> 换行
 * 2026-10-25
 */
include_once __DIR__.'/cls_xpyun.php';

class cls_printer
{
    //小票种类 => 标题
    public const KINDS = ['kitchen'=>'后厨联','rider'=>'骑手联'];
    //每个任务最多尝试次数
    private const MAX_TRIES = 5;
    //下单超过这么久还没打出来就放弃，避免很久以后打出旧单
    private const GIVE_UP_MINUTES = 30;
    private const WIDTH = 32;

    private cls_xpyun $xpyun;

    public function __construct()
    {
        $this->xpyun = new cls_xpyun();
    }

    /**
     * 给订单所在商户的每台启用中的芯烨云打印机生成后厨联、骑手联打印任务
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
     * 打印某个订单刚生成的任务（付款成功后立即调用）
     * @param cls_postgresql $db
     * @param int $orderId
     */
    public function printOrder(cls_postgresql $db, int $orderId): void
    {
        $this->run($db,"order_id=$orderId and status=0");
    }

    /**
     * 定时任务：放弃太久的任务，重试失败的、卡住的、没来得及立即打印的
     * @param cls_postgresql $db
     * @return int 本轮处理的任务数
     */
    public function retry(cls_postgresql $db): int
    {
        $pre = $db->tablePre;
        $giveUp = self::GIVE_UP_MINUTES;
        $db->query("update {$pre}print_job j set status=9,error=case when j.error='' then '超时未打印' else j.error end,updated_at=now() "
            ."from {$pre}order o where o.id=j.order_id and j.status in (0,2,3) and o.paid_at < now() - interval '$giveUp minutes'");
        return $this->run($db,"(status=0 and created_at < now() - interval '30 seconds')"
            ." or (status=2 and updated_at < now() - interval '1 minute')"
            ." or (status=3 and updated_at < now() - interval '5 minutes')");
    }

    /**
     * 认领并打印符合条件的任务：先改成打印中（status=3）再打，立即打印和定时任务同时跑也不会重复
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
            }else{
                $res = $this->xpyun->print($printer->sn,$this->ticket($order,$job->kind),(int)$printer->copies);
                if($res['ok']){
                    $db->update('print_job',['id'=>(int)$job->id],['status'=>1,'error'=>'','xp_order_id'=>mb_substr($res['id'],0,64),'updated_at'=>date('c')]);
                    $db->query("update {$pre}order set print_count=print_count+1 where id=".(int)$job->order_id);
                    continue;
                }
                $error = $res['msg'];
            }
            //打印机停用、订单不存在不用再试；其余失败等定时任务重试
            $final = (int)$job->tries >= self::MAX_TRIES || !$printer || !$order || (int)$printer->status !== 1;
            $db->update('print_job',['id'=>(int)$job->id],['status'=>$final ? 9 : 2,'error'=>mb_substr($error,0,255),'updated_at'=>date('c')]);
        }
        return count($jobs);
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
        $order = $db->fetch_object($db->query("select o.order_no,o.serial_no,o.items_total,o.delivery_fee,o.pay_total,o.building_name,o.floor,o.room,"
            ."o.contact_name,o.contact_phone,o.delivery_time,o.remark,to_char(o.paid_at,'MM-DD HH24:MI') as paid_at,s.name as shop_name "
            ."from {$pre}order o join {$pre}shop s on s.id=o.shop_id where o.id=$orderId"))[0] ?? null;
        if($order){
            $order->items = $db->select('order_item',"where order_id=$orderId order by id",'name,price,count');
        }
        return $order;
    }

    /**
     * 小票内容
     * - 后厨联：菜品和数量放大，加上备注，不印价格和收货信息
     * - 骑手联：宿舍楼房间放大，收餐人、打码的电话、金额、订单号二维码
     * @param object $o loadOrder() 的结果
     * @param string $kind kitchen / rider
     * @return string
     */
    public function ticket(object $o, string $kind): string
    {
        $line = str_repeat('-',self::WIDTH).'<BR>';
        $serial = (int)$o->serial_no ? '#'.(int)$o->serial_no.' ' : '';
        $delivery = $o->delivery_time === 'now' ? '立即送出' : '预约 '.$o->delivery_time.' 送达';
        $remark = trim((string)$o->remark);

        //芯烨云没有飞鹅的 <CB>，居中放大要写成 <C><B>…</B></C>
        $t = '<C><B>'.$serial.self::KINDS[$kind].'</B></C><BR>';
        $t .= '<C>'.self::text($o->shop_name).'</C><BR>';
        $t .= '<B>'.$delivery.'</B><BR>';
        $t .= $line;
        if($kind === 'kitchen'){
            foreach ($o->items as $item){
                //放大一倍：一行 16 个半角字符；菜名太长换行时每行各自放大，标签不跨行
                $row = self::row(self::text($item->name),'x'.(int)$item->count,self::WIDTH / 2);
                $t .= '<B>'.str_replace('<BR>','</B><BR><B>',$row).'</B><BR>';
            }
            $t .= $line;
            if($remark !== ''){
                $t .= '<B>备注：'.self::text($remark).'</B><BR>';
            }
            $t .= '付款时间：'.$o->paid_at.'<BR>';
            $t .= '订单号：'.$o->order_no.'<BR><BR>';
            return $t;
        }
        $t .= '<B>'.self::text($o->building_name).' '.(int)$o->floor.'层 '.self::text($o->room).'</B><BR>';
        $t .= '收餐人：'.self::text($o->contact_name).' '.self::maskPhone($o->contact_phone).'<BR>';
        $t .= $line;
        foreach ($o->items as $item){
            $t .= self::row(self::text($item->name),'x'.(int)$item->count.'  '.self::yuan((int)$item->price * (int)$item->count)).'<BR>';
        }
        $t .= self::row('配送费',self::yuan((int)$o->delivery_fee)).'<BR>';
        $t .= '<BOLD>'.self::row('实付',self::yuan((int)$o->pay_total)).'</BOLD><BR>';
        $t .= $line;
        if($remark !== ''){
            $t .= '备注：'.self::text($remark).'<BR>';
        }
        $t .= '付款时间：'.$o->paid_at.'<BR>';
        $t .= '订单号：'.$o->order_no.'<BR>';
        $t .= '<QR>'.$o->order_no.'</QR><BR>';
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
