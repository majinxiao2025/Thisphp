<?php
/**
 * 微信支付 APIv3：代理后台用来给取消/同意退款的订单原路退款(与 ../shop_admin 的同名类相同)
 * 签名、验签与 ../api 的 cls_wxpay 相同；退款单号固定为「订单号R」，和 api 的自动拒单退款是同一个号，微信只会退一次
 * 配置在 config.php 的 wxpay，APIv3 密钥放服务器的 config.local.php；商户私钥和微信支付公钥是服务器上的文件（/etc/qindian/wxpay/）
 * 2026-10-25
 */
class cls_wxpay
{
    private const HOST = 'https://api.mch.weixin.qq.com';

    private object $cfg;

    public function __construct()
    {
        $this->cfg = $GLOBALS['config']->wxpay;
    }

    /**
     * 凭证是否都配好了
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
     * 申请退款（原路退回），重复调用微信只会退一次
     * @param string $orderNo 商户订单号
     * @param int $total 订单实付金额（分）
     * @param int $amount 退款金额（分）
     * @param string $reason 退款原因，会显示在用户的微信支付凭证里
     * @return bool 微信是否已受理（SUCCESS/PROCESSING）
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

    /**
     * @return array|null 成功（2xx 且验签通过）返回响应 JSON；失败返回 null，原因写日志
     */
    private function request(string $method, string $path, ?array $data = null): ?array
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
            CURLOPT_HTTPHEADER=>['Authorization: '.$auth,'Accept: application/json','Content-Type: application/json','User-Agent: qindian-global-admin'],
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
        if($resBody === false){
            error_log("[wxpay] $method $path 请求失败: ".curl_error($ch));
            return null;
        }
        if($status < 200 || $status >= 300){
            error_log("[wxpay] $method $path HTTP $status: $resBody");
            return null;
        }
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
     * 用「微信支付公钥」验证响应签名：公钥 ID 要对得上、时间戳在 5 分钟内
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
