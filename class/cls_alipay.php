<?php
require_once __DIR__.'/cls_setting.php';
/**
 * 支付宝「单笔转账到支付宝账户」（alipay.fund.trans.uni.transfer），用于商户、配送员提现打款
 * 配置在代理后台「系统设置 → 支付宝转账」（qd_setting 的 alipay，见 cls_setting::pages()）：
 *   APPID、应用私钥、应用公钥证书、支付宝公钥证书、支付宝根证书（资金类接口必须用公钥证书模式）
 * 不用支付宝 SDK，按开放平台规则自己签名（RSA2）、验签；证书序列号的算法与官方 SDK 一致
 * 同一笔提现的 out_biz_no 固定（qdcash + 提现 id），重复请求支付宝不会重复打款
 * 2026-11-02
 */
class cls_alipay
{
    private const GATEWAY = 'https://openapi.alipay.com/gateway.do';
    private const METHOD_TRANSFER = 'alipay.fund.trans.uni.transfer';
    private const METHOD_QUERY = 'alipay.fund.trans.common.query';

    private array $cfg;

    public function __construct(cls_postgresql $db)
    {
        $this->cfg = (new cls_setting())->get($db,'alipay');
    }

    /**
     * 开关打开并且 APPID、私钥、三个证书都填了
     */
    public function enabled(): bool
    {
        foreach (['app_id','app_private_key','app_cert','alipay_cert','root_cert'] as $k){
            if(trim((string)($this->cfg[$k] ?? '')) === ''){
                return false;
            }
        }
        return (string)($this->cfg['enabled'] ?? '0') === '1';
    }

    /**
     * 转账到支付宝账户
     * @param string $outBizNo 商户订单号，同一笔提现固定
     * @param string $amount 金额（元，两位小数）
     * @param string $account 收款人支付宝账号（手机号或邮箱）
     * @param string $name 收款人真实姓名（支付宝会校验）
     * @param string $remark 转账备注
     * @return array ['status'=>'success'|'fail'|'unknown', 'orderId'=>支付宝转账单号, 'msg'=>失败原因]
     *   success 已到账；fail 明确失败（没扣钱，可以改正后重试）；unknown 结果不确定（网络错误、处理中），稍后用同一个单号再点会查询或重试
     */
    public function transfer(string $outBizNo, string $amount, string $account, string $name, string $remark): array
    {
        $res = $this->call(self::METHOD_TRANSFER,[
            'out_biz_no'=>$outBizNo,
            'trans_amount'=>$amount,
            'product_code'=>'TRANS_ACCOUNT_NO_PWD',
            'biz_scene'=>'DIRECT_TRANSFER',
            'order_title'=>mb_substr((string)($this->cfg['order_title'] ?? '') ?: '提现',0,30),
            'payee_info'=>['identity'=>$account,'identity_type'=>'ALIPAY_LOGON_ID','name'=>$name],
            'remark'=>mb_substr($remark,0,50),
        ]);
        if($res === null){
            return ['status'=>'unknown','orderId'=>'','msg'=>'请求支付宝失败，请稍后再试'];
        }
        if(($res['code'] ?? '') === '10000'){
            $status = $res['status'] ?? '';
            if($status === 'SUCCESS'){
                return ['status'=>'success','orderId'=>(string)($res['order_id'] ?? ''),'msg'=>''];
            }
            return ['status'=>$status === 'FAIL' ? 'fail' : 'unknown','orderId'=>(string)($res['order_id'] ?? ''),'msg'=>$status === 'FAIL' ? '支付宝转账失败' : '支付宝处理中，请稍后再点一次查询结果'];
        }
        $sub = (string)($res['sub_code'] ?? '');
        //重复提交（之前已经受理过）：查一下这笔的结果
        if(in_array($sub,['DUPLICATE_BIZ_NO','ORDER_ALREADY_EXISTS'],true) || $sub === 'SYSTEM_ERROR' || ($res['code'] ?? '') === '20000'){
            return $this->query($outBizNo);
        }
        return ['status'=>'fail','orderId'=>'','msg'=>trim(($res['sub_msg'] ?? '') ?: ($res['msg'] ?? '支付宝转账失败'))];
    }

    /**
     * 按 out_biz_no 查转账结果
     */
    public function query(string $outBizNo): array
    {
        $res = $this->call(self::METHOD_QUERY,['out_biz_no'=>$outBizNo,'product_code'=>'TRANS_ACCOUNT_NO_PWD','biz_scene'=>'DIRECT_TRANSFER']);
        if($res === null || ($res['code'] ?? '') !== '10000'){
            //查不到说明支付宝没受理过，可以重新发起
            if(($res['sub_code'] ?? '') === 'ORDER_NOT_EXIST'){
                return ['status'=>'fail','orderId'=>'','msg'=>'支付宝没有这笔转账，可以重新打款'];
            }
            return ['status'=>'unknown','orderId'=>'','msg'=>'查询支付宝转账结果失败：'.(($res['sub_msg'] ?? '') ?: ($res['msg'] ?? '网络错误'))];
        }
        return match($res['status'] ?? ''){
            'SUCCESS'=>['status'=>'success','orderId'=>(string)($res['order_id'] ?? ''),'msg'=>''],
            'FAIL','REFUND','CLOSED'=>['status'=>'fail','orderId'=>'','msg'=>'支付宝转账失败：'.(($res['fail_reason'] ?? '') ?: $res['status'])],
            default=>['status'=>'unknown','orderId'=>(string)($res['order_id'] ?? ''),'msg'=>'支付宝处理中，请稍后再点一次查询结果'],
        };
    }

    /**
     * 调用开放平台接口，返回验签通过的 xxx_response 内容；网络错误、验签失败返回 null（写日志）
     */
    private function call(string $method, array $biz): ?array
    {
        $params = [
            'app_id'=>trim($this->cfg['app_id']),
            'method'=>$method,
            'format'=>'JSON',
            'charset'=>'utf-8',
            'sign_type'=>'RSA2',
            'timestamp'=>date('Y-m-d H:i:s'),
            'version'=>'1.0',
            'app_cert_sn'=>self::certSN($this->cfg['app_cert']),
            'alipay_root_cert_sn'=>self::rootCertSN($this->cfg['root_cert']),
            'biz_content'=>json_encode($biz,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        ];
        $key = openssl_pkey_get_private(self::pem($this->cfg['app_private_key'],'PRIVATE KEY'));
        if(!$key || !openssl_sign(self::signContent($params),$sign,$key,OPENSSL_ALGO_SHA256)){
            error_log('[alipay] 应用私钥不正确，无法签名');
            return null;
        }
        $params['sign'] = base64_encode($sign);

        $ch = curl_init(self::GATEWAY);
        curl_setopt_array($ch,[
            CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>http_build_query($params),
            CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded;charset=utf-8'],
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_TIMEOUT=>15,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if(!is_string($body) || $body === ''){
            error_log("[alipay] $method 请求失败: $err");
            return null;
        }
        //验签：签名的是 xxx_response 的原始 JSON 文本
        $node = str_replace('.','_',$method).'_response';
        if(!preg_match('/"'.$node.'"\s*:\s*(\{.*?\})\s*,\s*"(?:alipay_cert_sn|sign)"/s',$body,$m)){
            error_log("[alipay] $method 返回异常: $body");
            return null;
        }
        $data = json_decode($body,true);
        $res = $data[$node] ?? null;
        $sig = $data['sign'] ?? '';
        //出错时（如参数错误）支付宝可能不带签名，这种结果只用来显示错误原因，不会被当成成功
        if($sig === ''){
            return is_array($res) && ($res['code'] ?? '') !== '10000' ? $res : null;
        }
        $pub = openssl_pkey_get_public($this->cfg['alipay_cert']);
        if(!$pub || openssl_verify($m[1],base64_decode($sig),$pub,OPENSSL_ALGO_SHA256) !== 1){
            error_log("[alipay] $method 验签失败: $body");
            return null;
        }
        return is_array($res) ? $res : null;
    }

    /**
     * 待签名字符串：去掉 sign 和空值，按参数名排序，k=v 用 & 连接
     */
    private static function signContent(array $params): string
    {
        ksort($params);
        $pairs = [];
        foreach ($params as $k=>$v){
            if($k !== 'sign' && $v !== '' && $v !== null){
                $pairs[] = "$k=$v";
            }
        }
        return implode('&',$pairs);
    }

    /**
     * 私钥可以是支付宝密钥工具生成的一行 base64，也可以带 -----BEGIN … ----- 头尾
     */
    private static function pem(string $key, string $type): string
    {
        $key = trim($key);
        if(str_contains($key,'-----BEGIN')){
            return $key;
        }
        $body = preg_replace('/\s+/','',$key);
        return "-----BEGIN $type-----\n".chunk_split($body,64,"\n")."-----END $type-----\n";
    }

    /**
     * 证书序列号：md5(签发者按倒序拼成 k=v,k=v + 十进制序列号)
     */
    public static function certSN(string $cert): string
    {
        $ssl = openssl_x509_parse($cert);
        return $ssl ? md5(self::issuer($ssl).self::serial($ssl)) : '';
    }

    /**
     * 根证书序列号：根证书文件里有多张证书，只取 RSA 签名的，各自算序列号后用 _ 连接
     */
    public static function rootCertSN(string $certs): string
    {
        $sns = [];
        foreach (explode('-----END CERTIFICATE-----',$certs) as $part){
            if(trim($part) === ''){
                continue;
            }
            $ssl = openssl_x509_parse($part.'-----END CERTIFICATE-----');
            if($ssl && in_array($ssl['signatureTypeLN'] ?? '',['sha1WithRSAEncryption','sha256WithRSAEncryption'],true)){
                $sns[] = md5(self::issuer($ssl).self::serial($ssl));
            }
        }
        return implode('_',$sns);
    }

    private static function issuer(array $ssl): string
    {
        $parts = [];
        foreach (array_reverse($ssl['issuer']) as $k=>$v){
            $parts[] = $k.'='.(is_array($v) ? implode(',',$v) : $v);
        }
        return implode(',',$parts);
    }

    /**
     * 十进制序列号；openssl 给的是 0x 开头的十六进制时转成十进制（大数，按字符串计算）
     */
    private static function serial(array $ssl): string
    {
        $sn = (string)$ssl['serialNumber'];
        if(!str_starts_with($sn,'0x')){
            return $sn;
        }
        $dec = '0';
        foreach (str_split(strtolower(substr($sn,2))) as $h){
            //dec = dec * 16 + h
            $carry = hexdec($h);
            $out = '';
            for($i = strlen($dec) - 1; $i >= 0; $i--){
                $n = (int)$dec[$i] * 16 + $carry;
                $out = ($n % 10).$out;
                $carry = intdiv($n,10);
            }
            while($carry > 0){
                $out = ($carry % 10).$out;
                $carry = intdiv($carry,10);
            }
            $dec = ltrim($out,'0') ?: '0';
        }
        return $dec;
    }
}
