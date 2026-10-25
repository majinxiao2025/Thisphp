<?php
/**
 * 小程序用户接口
 * 2026-10-22
 */
class clr_user extends controller
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * 小程序登录：用 wx.login 的 code 换 openid，返回 token
     * 之后的请求把 token 放在请求头 X-Token 中
     * POST /user/login  {"code":"..."}
     */
    public function login(): void
    {
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $code = json()->code ?? null;
        if(!is_string($code) || !preg_match('/^[\w-]{1,128}$/',$code)){
            $this->echo_error('参数错误');
        }
        $wechat = $this->config->wechat;
        if(empty($wechat->secret) || empty($this->config->authSecret)){
            error_log('[qindian] config wechat->secret 或 authSecret 未配置');
            $this->echo_error('服务器配置错误',500);
        }

        $url = 'https://api.weixin.qq.com/sns/jscode2session?'.http_build_query([
            'appid'=>$wechat->appid,
            'secret'=>$wechat->secret,
            'js_code'=>$code,
            'grant_type'=>'authorization_code',
        ]);
        $session = json_decode((string)inClass('curl')->get($url));
        if(empty($session->openid)){
            //微信返回的 errcode/errmsg 只写日志
            error_log('[qindian] jscode2session 失败: '.json_encode($session));
            $this->echo_error('登录失败，请重试',502);
        }

        $uid = $this->db->select_one('user',['openid'=>$session->openid],'id');
        if($uid === null){
            if(!$this->db->insert('user',['openid'=>$session->openid])){
                $this->echo_error('登录失败，请重试',500);
            }
            $uid = $this->db->getInsertId;
        }else{
            $this->db->update('user',['id'=>(int)$uid],['last_login_at'=>date('c')]);
        }
        $this->echo_json(['token'=>$this->signUid($uid)]);
    }

    /**
     * 当前用户的个人资料
     * GET /user/profile  请求头 X-Token
     * 返回 {"taste": 口味偏好（上次下单的备注，确认订单页默认填入）}
     * 2026-10-24
     */
    public function profile(): void
    {
        $uid = $this->tokenUid();
        if(!$uid){
            $this->echo_error('请先登录',401);
        }
        $this->echo_json([
            'taste'=>(string)$this->db->select_one('user',['id'=>$uid],'taste'),
        ]);
    }
}
