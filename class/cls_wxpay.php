<?php
/**
 * 微信支付 APIv3（小程序支付）：JSAPI 下单、小程序调起支付的参数、查单、关单、退款、支付回调验签解密
 * 配置在 config.php 的 wxpay，APIv3 密钥放 config.local.php；商户私钥和微信支付公钥是服务器上的文件（/etc/qindian/wxpay/）
 * 回调验签用「微信支付公钥」（Wechatpay-Serial 为公钥 ID），不使用平台证书
 * 文档：https://pay.weixin.qq.com/doc/v3/merchant/4012791897
 * 2026-10-25
 */
include_once __DIR__.'/cls_qindian.php'; //expireUnpaid() 退回红包用

class cls_wxpay
{
    private const HOST = 'https://api.mch.weixin.qq.com';

    private object $cfg;
    private string $appid;

    public function __construct()
    {
        $this->cfg = $GLOBALS['config']->wxpay;
        $this->appid = $GLOBALS['config']->wechat->appid;
    }

    /**
     * 凭证是否都配好了；没配好时支付功能整体关闭，下单流程照旧（订单停在待支付，不会被自动取消）
     * @return bool
     */
    public function enabled(): bool
    {
        $c = $this->cfg;
        return !empty($c->mchid) && !empty($c->serial) && !empty($c->pub_key_id)
            && is_string($c->api_v3_key ?? null) && strlen($c->api_v3_key) === 32
            && is_readable($c->key_path) && is_readable($c->pub_key_path);
    }

    /**
     * 未支付的订单多少分钟后自动取消
     * @return int
     */
    public function unpaidMinutes(): int
    {
        return max(1,(int)($this->cfg->unpaid_minutes ?? 15));
    }

    /**
     * 把超时未支付的外卖订单改为已取消；支付没开通时不处理（否则所有订单都会被取消）
     * 订单相关接口每次请求时调用，不依赖定时任务；微信那边下单时设了 time_expire，超时后也付不了款
     * 比支付截止时间多等 5 分钟再取消：截止前一刻付的款，回调可能晚几秒到，不能先把订单取消了
     * @param cls_postgresql $db
     */
    public function expireUnpaid(cls_postgresql $db): void
    {
        if(!$this->enabled()){
            return;
        }
        $minutes = $this->unpaidMinutes() + 5;
        $pre = $db->tablePre;
        //用了红包的退回去（还没过期的才有用）
        $res = $db->query("update {$pre}order set status=9,canceled_at=now() where status=0 and type in ('takeout','dinein') and created_at < now() - interval '$minutes minutes' returning id,user_coupon_id");
        foreach ($res ? $db->fetch_object($res) : [] as $o){
            if((int)($o->user_coupon_id ?? 0) > 0){
                cls_qindian::returnCoupon($db,(int)$o->id);
            }
        }
    }

    /**
     * JSAPI 下单，返回小程序 wx.requestPayment 需要的参数
     * 同一个订单号重复下单时，只要参数不变微信会返回同一个 prepay_id
     * @param string $orderNo 商户订单号（qd_order.order_no）
     * @param string $description 商品描述，最长 127 字节
     * @param int $total 金额(分)
     * @param string $openid 付款用户在本小程序下的 openid
     * @param int $expireAt 支付截止时间(时间戳)，过了这个时间微信不再接受支付
     * @return array|null {timeStamp, nonceStr, package, signType, paySign}；失败返回 null（原因写日志）
     */
    public function jsapiPay(string $orderNo, string $description, int $total, string $openid, int $expireAt): ?array
    {
        $res = $this->request('POST','/v3/pay/transactions/jsapi',[
            'appid'=>$this->appid,
            'mchid'=>$this->cfg->mchid,
            'description'=>mb_strcut($description,0,127),
            'out_trade_no'=>$orderNo,
            'time_expire'=>date(DATE_RFC3339,$expireAt),
            'notify_url'=>$this->cfg->notify_url,
            'amount'=>['total'=>$total,'currency'=>'CNY'],
            'payer'=>['openid'=>$openid],
        ]);
        $prepayId = $res['prepay_id'] ?? null;
        if(!$prepayId){
            return null;
        }
        $timeStamp = (string)time();
        $nonceStr = bin2hex(random_bytes(16));
        $package = "prepay_id=$prepayId";
        return [
            'timeStamp'=>$timeStamp,
            'nonceStr'=>$nonceStr,
            'package'=>$package,
            'signType'=>'RSA',
            'paySign'=>$this->sign("$this->appid\n$timeStamp\n$nonceStr\n$package\n"),
        ];
    }

    /**
     * 按商户订单号查单
     * @param string $orderNo
     * @return array|null 微信返回的支付订单（trade_state、amount、transaction_id、success_time 等），查不到或失败返回 null
     */
    public function query(string $orderNo): ?array
    {
        return $this->request('GET','/v3/pay/transactions/out-trade-no/'.rawurlencode($orderNo).'?mchid='.rawurlencode($this->cfg->mchid));
    }

    /**
     * 关单：取消订单时调用，之后这个订单号不能再支付；没下过单或已关闭也没关系
     * @param string $orderNo
     */
    public function close(string $orderNo): void
    {
        //没发起过支付的订单微信会返回 404，属于正常情况，不记日志
        $this->request('POST','/v3/pay/transactions/out-trade-no/'.rawurlencode($orderNo).'/close',['mchid'=>$this->cfg->mchid],true);
    }

    /**
     * 支付回调：验证微信支付的签名，再用 APIv3 密钥解密 resource
     * @param array $headers 请求头（键为小写）
     * @param string $body 原始请求体
     * @return array|null 解密后的支付订单；签名不对、超时或解密失败返回 null
     */
    public function parseNotify(array $headers, string $body): ?array
    {
        if(!$this->verify($headers,$body)){
            return null;
        }
        $resource = json_decode($body,true)['resource'] ?? null;
        if(!is_array($resource) || ($resource['algorithm'] ?? '') !== 'AEAD_AES_256_GCM'){
            return null;
        }
        $data = base64_decode($resource['ciphertext'] ?? '',true);
        if($data === false || strlen($data) <= 16){
            return null;
        }
        //密文最后 16 字节是认证标签
        $plain = openssl_decrypt(substr($data,0,-16),'aes-256-gcm',$this->cfg->api_v3_key,OPENSSL_RAW_DATA,
            $resource['nonce'] ?? '',substr($data,-16),$resource['associated_data'] ?? '');
        $tx = $plain === false ? null : json_decode($plain,true);
        return is_array($tx) ? $tx : null;
    }

    /**
     * 调用微信支付接口：请求按商户私钥签名，响应用微信支付公钥验签
     * @param string $method GET / POST
     * @param string $path 以 /v3/ 开头，可以带查询串
     * @param array|null $data POST 的 JSON 内容
     * @param bool $quiet404 404 时不写日志
     * @return array|null 成功（2xx）返回响应 JSON（关单这类没有内容的返回 []）；失败返回 null，原因写日志
     */
    /**
     * 申请退款（原路退回）。退款单号按订单固定，重复调用微信只会退一次，失败了可以放心重试
     * 不传退款回调地址：受理成功（SUCCESS/PROCESSING）就算退款，到账一般几分钟内
     * @param string $orderNo 商户订单号
     * @param int $total 订单实付金额（分）
     * @param int $amount 退款金额（分）
     * @param string $reason 退款原因，会显示在用户的微信支付凭证里
     * @return bool 微信是否已受理
     */
    public function refund(string $orderNo, int $total, int $amount, string $reason): bool
    {
        $res = $this->request('POST','/v3/refund/domestic/refunds',[
            'out_trade_no'=>$orderNo,
            'out_refund_no'=>$orderNo.'R',
            'reason'=>mb_substr($reason,0,80),
            'amount'=>['refund'=>$amount,'total'=>$total,'currency'=>'CNY'],
        ]);
        return in_array($res['status'] ?? '',['SUCCESS','PROCESSING'],true);
    }

    private function request(string $method, string $path, ?array $data = null, bool $quiet404 = false): ?array
    {
        $body = $data === null ? '' : json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $timestamp = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $signature = $this->sign("$method\n$path\n$timestamp\n$nonce\n$body\n");
        $auth = sprintf('WECHATPAY2-SHA256-RSA2048 mchid="%s",nonce_str="%s",signature="%s",timestamp="%s",serial_no="%s"',
            $this->cfg->mchid,$nonce,$signature,$timestamp,$this->cfg->serial);

        $headers = [];
        $ch = curl_init(self::HOST.$path);
        curl_setopt_array($ch,[
            CURLOPT_CUSTOMREQUEST=>$method,
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>10,
            CURLOPT_HTTPHEADER=>['Authorization: '.$auth,'Accept: application/json','Content-Type: application/json','User-Agent: qindian-api'],
            CURLOPT_HEADERFUNCTION=>function($ch,$line) use (&$headers){
                $parts = explode(':',$line,2);
                if(count($parts) === 2){
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if($method === 'POST'){
            curl_setopt($ch,CURLOPT_POSTFIELDS,$body);
        }
        $resBody = curl_exec($ch);
        $status = curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        if($resBody === false){
            error_log("[wxpay] $method $path 请求失败: $error");
            return null;
        }
        if($status < 200 || $status >= 300){
            if(!($quiet404 && $status === 404)){
                error_log("[wxpay] $method $path HTTP $status: $resBody");
            }
            return null;
        }
        //204 等没有内容的响应不带签名
        if($resBody === ''){
            return [];
        }
        if(!$this->verify($headers,$resBody)){
            error_log("[wxpay] $method $path 响应验签失败");
            return null;
        }
        $json = json_decode($resBody,true);
        return is_array($json) ? $json : null;
    }

    /**
     * 用商户 API 证书私钥做 SHA256withRSA 签名
     * @param string $message
     * @return string base64 签名
     */
    private function sign(string $message): string
    {
        $key = openssl_pkey_get_private('file://'.$this->cfg->key_path);
        if(!$key || !openssl_sign($message,$signature,$key,OPENSSL_ALGO_SHA256)){
            error_log('[wxpay] 商户私钥签名失败');
            return '';
        }
        return base64_encode($signature);
    }

    /**
     * 验证微信支付的签名（响应和回调通用）：公钥 ID 要对得上、时间戳在 5 分钟内
     * @param array $headers 键为小写
     * @param string $body
     * @return bool
     */
    private function verify(array $headers, string $body): bool
    {
        $timestamp = $headers['wechatpay-timestamp'] ?? '';
        $nonce = $headers['wechatpay-nonce'] ?? '';
        $signature = base64_decode($headers['wechatpay-signature'] ?? '',true);
        if(($headers['wechatpay-serial'] ?? '') !== $this->cfg->pub_key_id || !ctype_digit($timestamp)
            || abs(time() - (int)$timestamp) > 300 || $nonce === '' || $signature === false){
            return false;
        }
        $key = openssl_pkey_get_public('file://'.$this->cfg->pub_key_path);
        return $key && openssl_verify("$timestamp\n$nonce\n$body\n",$signature,$key,OPENSSL_ALGO_SHA256) === 1;
    }
}
