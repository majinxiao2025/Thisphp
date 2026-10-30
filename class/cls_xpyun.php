<?php
/**
 * 芯烨云打印开放平台：打印小票、添加打印机、查询打印机状态
 * 签名：sha1(开发者账号 + UserKEY + 秒级时间戳)；配置在 config.php 的 xpyun，UserKEY 放 config.local.php
 * 打印机要先添加到开发者账号下（tools/xpyun_bind.php 或芯烨云后台）才能打印
 * 2026-10-25
 */
class cls_xpyun
{
    private const HOST = 'https://open.xpyun.net/api/openapi';

    private object $cfg;

    public function __construct()
    {
        $this->cfg = $GLOBALS['config']->xpyun;
    }

    /**
     * 开发者账号和 UserKEY 都配好了才打印；没配好时不生成打印任务
     * @return bool
     */
    public function enabled(): bool
    {
        return !empty($this->cfg->user) && !empty($this->cfg->user_key);
    }

    /**
     * 打印小票：不检查打印机是否在线（mode=1），离线时芯烨云把小票缓存起来，打印机一上线马上打印
     * 返回成功只说明芯烨云收下了，打没打出来要用 printed() 查
     * @param string $sn 打印机编号
     * @param string $content 小票内容（芯烨云排版标签，如 <C> <B> <BR>）
     * @param int $copies 份数
     * @param int $expiresIn 缓存有效期（秒），超过还没打出来芯烨云就丢弃，避免很久以后打出旧单
     * @param string $idempotent 防重复打印标识：5 分钟内同一个标识只打一次（重试时不会打两张）
     * @return array ['ok'=>是否成功, 'id'=>芯烨云打印订单号, 'msg'=>失败原因]
     */
    public function print(string $sn, string $content, int $copies, int $expiresIn, string $idempotent): array
    {
        $res = $this->request('/xprinter/print',[
            'sn'=>$sn,
            'content'=>$content,
            'copies'=>max(1,$copies),
            'mode'=>1,
            'expiresIn'=>min(86399,max(60,$expiresIn)),
            'idempotent'=>$idempotent,
        ]);
        if(($res['code'] ?? null) === 0){
            return ['ok'=>true,'id'=>(string)($res['data'] ?? ''),'msg'=>''];
        }
        return ['ok'=>false,'id'=>'','msg'=>$res ? ($res['msg'] ?? '').'('.($res['code'] ?? '').')' : '请求芯烨云失败'];
    }

    /**
     * 小票是否已经打出来（芯烨云的状态有约 5 秒缓存，刚打出来可能还查到未打印）
     * @param string $orderId print() 返回的芯烨云打印订单号
     * @return bool|null 查询失败返回 null
     */
    public function printed(string $orderId): ?bool
    {
        $res = $this->request('/xprinter/queryOrderState',['orderId'=>$orderId]);
        return ($res['code'] ?? null) === 0 ? (bool)$res['data'] : null;
    }

    /**
     * 把打印机添加到开发者账号下，已添加过的会在结果里说明
     * @param array $printers [['sn'=>'编号','name'=>'名称'], ...]
     * @return array|null 芯烨云原始返回
     */
    public function addPrinters(array $printers): ?array
    {
        return $this->request('/xprinter/addPrinters',['items'=>$printers]);
    }

    /**
     * 打印机状态
     * @param string $sn
     * @return int|null 0 离线 1 在线正常 2 在线异常（缺纸等）；查询失败返回 null
     */
    public function status(string $sn): ?int
    {
        $res = $this->request('/xprinter/queryPrinterStatus',['sn'=>$sn]);
        return ($res['code'] ?? null) === 0 ? (int)$res['data'] : null;
    }

    /**
     * 调用芯烨云接口，自动带上账号、时间戳和签名
     * @param string $path
     * @param array $data
     * @return array|null 返回 JSON（code 为 0 表示成功）；网络错误返回 null 并写日志
     */
    private function request(string $path, array $data): ?array
    {
        $timestamp = (string)time();
        $data += [
            'user'=>$this->cfg->user,
            'timestamp'=>$timestamp,
            'sign'=>sha1($this->cfg->user.$this->cfg->user_key.$timestamp),
        ];
        $ch = curl_init(self::HOST.$path);
        curl_setopt_array($ch,[
            CURLOPT_POST=>true,
            CURLOPT_POSTFIELDS=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER=>['Content-Type: application/json;charset=UTF-8'],
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>10,
        ]);
        $body = curl_exec($ch);
        if($body === false){
            error_log("[xpyun] $path 请求失败: ".curl_error($ch));
            return null;
        }
        $json = json_decode($body,true);
        if(!is_array($json)){
            error_log("[xpyun] $path 返回异常: $body");
            return null;
        }
        if(($json['code'] ?? null) !== 0){
            error_log("[xpyun] $path 失败: $body");
        }
        return $json;
    }
}
