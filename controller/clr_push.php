<?php
/**
 * 商户 App（../merchant_app）的新订单提醒：签发连接实时推送服务（配送端的 qindian-ws，wss://delivery.qindian.link/ws）用的 token
 * token 格式 s商户id.过期时间戳.HMAC-SHA256 前 32 位，和配送员的 token 共用配送端 config.local.php 里的 push->secret（这里直接读，不另存一份）
 * App 每次打开、网页登录着的时候来取一次（GET /push/ticket），存在本机给后台常驻的提醒服务用，所以有效期给 7 天；过期后提醒服务停下，提示重新登录
 * 推送服务只按商户推：新订单、顾客申请退款、催单、已付款的订单被取消（见 delivery/tools/ws_server.php 的 dispatchShop()）
 * 2026-11-15
 */
class clr_push extends controller
{
    private const TTL = 7 * 86400;

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * GET /push/ticket（App 带着网页的登录 cookie 请求，没登录返回 401）
     * 返回 {"token": "...", "url": "wss://delivery.qindian.link/ws", "expires": 时间戳, "shop": 店名}
     */
    //不能叫 token()：和 controller::token() 同名会 Fatal
    public function ticket()
    {
        $u = $this->user();
        $secret = self::secret();
        if($secret === ''){
            $this->fail('实时提醒还没开通');
        }
        $expires = time() + self::TTL;
        $body = 's'.(int)$u->shop_id.'.'.$expires;
        header('Cache-Control: no-store');
        $this->echo_json([
            'token'=>$body.'.'.substr(hash_hmac('sha256',$body,$secret),0,32),
            'url'=>'wss://delivery.qindian.link/ws',
            'expires'=>$expires,
            'shop'=>$u->shop_name,
        ]);
    }

    /**
     * 推送密钥：读配送端的配置（服务器上两个站点是 /www/qindian/ 下的兄弟目录），读不到返回空串
     */
    private static function secret(): string
    {
        $file = __DIR__.'/../../delivery/config.php';
        if(!is_file($file)){
            return '';
        }
        //配送端的 config.php 用 $_SERVER['HTTP_HOST'] 推导站点地址，这里只要 push->secret
        $cfg = (static fn() => require $file)();
        return (string)($cfg->push->secret ?? '');
    }
}
