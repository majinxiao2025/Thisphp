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
        inClass('qindian'); //加载 cls_qindian，下面用到它的静态方法
        include_once 'class/cls_photo.php'; //下面用到它的常量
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
     * 返回 {"taste": 口味偏好（上次下单的备注，确认订单页默认填入）, "nickname": 昵称, "avatar": 头像地址}，没设置的为空字符串
     * 2026-10-24
     */
    public function profile(): void
    {
        $user = $this->db->select_one('user',['id'=>$this->requireUid()],'taste,nickname,avatar');
        $this->echo_json([
            'taste'=>(string)($user->taste ?? ''),
            'nickname'=>(string)($user->nickname ?? ''),
            'avatar'=>(string)($user->avatar ?? ''),
        ]);
    }

    /**
     * 保存昵称（小程序「头像昵称填写」的 input type="nickname"，微信已做过内容安全检查）
     * POST /user/nickname  {"nickname": "..."}  请求头 X-Token
     * 返回 {"nickname": 保存后的昵称}
     * 2026-10-30
     */
    public function nickname(): void
    {
        $uid = $this->requireUid();
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $nickname = cls_qindian::text(json()->nickname ?? null,20);
        if($nickname === null){
            $this->echo_error('昵称不能超过 20 个字');
        }
        if($nickname === ''){
            $this->echo_error('请填写昵称');
        }
        $this->db->update('user',['id'=>$uid],['nickname'=>$nickname]);
        $this->echo_json(['nickname'=>$nickname]);
    }

    /**
     * 上传头像（小程序 wx.uploadFile，文件字段名 file），裁成 200x200 的 JPEG 保存，旧头像文件删掉
     * POST /user/avatar  请求头 X-Token
     * 返回 {"avatar": 头像地址}
     * 2026-10-30
     */
    public function avatar(): void
    {
        $uid = $this->requireUid();
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $file = $_FILES['file'] ?? null;
        if(!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])){
            $this->echo_error('上传失败，请重试');
        }
        if($file['size'] <= 0 || $file['size'] > $this->config->upload->max_bytes){
            $this->echo_error('图片太大，请换一张');
        }
        $avatar = inClass('avatar');
        $url = $avatar->save($file['tmp_name']);
        if(!$url){
            $this->echo_error('图片格式不支持，请换一张');
        }
        $old = (string)$this->db->select_one('user',['id'=>$uid],'avatar');
        $this->db->update('user',['id'=>$uid],['avatar'=>$url]);
        if($old !== ''){
            $avatar->delete($old);
        }
        $this->echo_json(['avatar'=>$url]);
    }

    /**
     * 上传照片（评价、申请退款、投诉时附的图），先上传拿到地址，提交时把地址一起带上
     * POST /user/image?type=comment|refund|complaint  请求头 X-Token，文件字段名 file
     * 返回 {"url": 图片地址}
     * 2026-10-31
     */
    public function image(): void
    {
        $this->requireUid();
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $kind = get('type');
        if(!is_string($kind) || !isset(cls_photo::KINDS[$kind])){
            $this->echo_error('参数错误');
        }
        $file = $_FILES['file'] ?? null;
        if(!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])){
            $this->echo_error('上传失败，请重试');
        }
        if($file['size'] <= 0 || $file['size'] > $this->config->upload->max_bytes){
            $this->echo_error('图片太大，请换一张');
        }
        $url = inClass('photo')->save($file['tmp_name'],$kind);
        if(!$url){
            $this->echo_error('图片格式不支持，请换一张');
        }
        $this->echo_json(['url'=>$url]);
    }

    /**
     * 用微信绑定的手机号：小程序 getPhoneNumber 按钮给的 code 换手机号，填收货地址时用
     * 只返回给小程序填进表单，不单独保存（保存地址时才存）
     * 微信的收费能力，每次成功调用都计费
     * POST /user/phone  {"code": "..."}  请求头 X-Token
     * 返回 {"phone": "13800000000"}
     * 2026-10-31
     */
    public function phone(): void
    {
        $this->requireUid();
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $code = json()->code ?? null;
        if(!is_string($code) || !preg_match('/^[\w-]{1,128}$/',$code)){
            $this->echo_error('参数错误');
        }
        $wechat = inClass('wechat');
        $phone = $wechat->enabled() ? $wechat->phoneNumber($code) : null;
        if(!$phone){
            $this->echo_error('获取手机号失败，请手动填写',502);
        }
        $this->echo_json(['phone'=>$phone]);
    }

    /**
     * 当前登录的用户 id，没登录直接输出 401
     * @return int
     */
    private function requireUid(): int
    {
        $uid = $this->tokenUid();
        if(!$uid){
            $this->echo_error('请先登录',401);
        }
        return $uid;
    }
}
