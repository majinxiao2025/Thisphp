<?php
/**
 * 系统设置：字段声明 + 读写 qd_setting + 表单校验 + 批量同步到商户/配送员
 *
 * 字段格式：['key','label','type','options'=>[值=>文字],'default','help','unit','min','max','step','max_len','prefix','col']
 *   type：radio 单选 | checks 多选 | number 数字 | text 文本 | url 图片/链接地址 | lines 每行一个地址
 *         time 时:分 | date 日期 | datetime 日期时间(空为 null) | ids 逗号分隔的 ID 列表 | ref 关联记录 ID('ref'=>表名，控制器填 options 渲染成下拉)
 *         secret 密钥(页面不回显，留空提交表示不修改) | textarea 多行文本 | ranges 每行一个时间段 HH:MM-HH:MM
 *   col ：只用于批量设置，表示直接写商户扩展表 qd_store / 配送员表的这一列；没有 col/shop_col 的写进 settings(jsonb)
 *   shop_col：只用于商户批量设置，表示写顾客端 qd_shop 的这一列(按元填写，存为分)
 * 2026-10-22
 */
class cls_setting
{
    private const YES_NO = ['1'=>'是','0'=>'否'];
    private const SHOW_HIDE = ['1'=>'显示','0'=>'不显示'];
    private const ON_OFF = ['1'=>'开启','0'=>'关闭'];
    private const ALLOW = ['1'=>'允许','0'=>'不允许'];

    public function __construct($params = '')
    {
    }

    /**
     * 普通设置页：页面 key => [标题, 分组 => 字段]
     * @return array
     */
    public function pages(): array
    {
        return [
            'basic'=>['基础设置',[
                '展示'=>[
                    ['key'=>'sales_mode','label'=>'月销累加方式','type'=>'radio','options'=>['all'=>'外卖自提都加','takeout'=>'只加外卖'],'default'=>'all'],
                    ['key'=>'home_sort','label'=>'首页商家排序方式','type'=>'radio','options'=>['sort'=>'按排序大小排序','hot'=>'按热度排序','distance'=>'离我最近','sales'=>'销量最高','score'=>'评分最高','sort_distance'=>'先按排序大小，再按距离排序'],'default'=>'sort'],
                    ['key'=>'brand_sort','label'=>'品牌商家排序','type'=>'radio','options'=>['random'=>'随机排序','sales'=>'按销量排序'],'default'=>'random'],
                    ['key'=>'show_out_range','label'=>'超出商家配送范围是否显示','type'=>'radio','options'=>self::SHOW_HIDE,'default'=>'1'],
                    ['key'=>'ride_distance','label'=>'外卖订单是否计算骑行距离','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'show_route','label'=>'订单详情是否显示路线','type'=>'radio','options'=>self::SHOW_HIDE,'default'=>'1'],
                ],
                '分账'=>[
                    ['key'=>'split_enable','label'=>'是否开启分账','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'helipay_sub_mch','label'=>'合利宝子商户号','type'=>'text','max_len'=>64],
                    ['key'=>'helipay_market_account','label'=>'合利宝营销账户','type'=>'text','max_len'=>64],
                    ['key'=>'rebate_pid','label'=>'rebate_pid(返佣PID)','type'=>'text','max_len'=>64],
                    ['key'=>'school_name','label'=>'学校名称','type'=>'text','max_len'=>100],
                    ['key'=>'school_id','label'=>'学校ID','type'=>'text','max_len'=>64],
                    ['key'=>'scene_name','label'=>'场景名称','type'=>'text','max_len'=>100],
                    ['key'=>'scene_id','label'=>'场景ID','type'=>'text','max_len'=>64],
                    ['key'=>'subject_name','label'=>'subject名称','type'=>'text','max_len'=>100],
                    ['key'=>'sxf_split','label'=>'天阙随行付是否开启分账','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'sxf_sub_mch','label'=>'天阙随行付子商户号','type'=>'text','max_len'=>64],
                ],
            ]],
            //商户、配送员提现时用支付宝「单笔转账到支付宝账户」打款，见 cls_alipay；资金类接口要用公钥证书模式
            'alipay'=>['支付宝转账（提现打款）',[
                '接口'=>[
                    ['key'=>'enabled','label'=>'是否开启','type'=>'radio','options'=>self::YES_NO,'default'=>'0','help'=>'开启后，提现申请里收款账户是支付宝的，可以点「支付宝打款」直接转账到对方支付宝'],
                    ['key'=>'app_id','label'=>'APPID','type'=>'text','max_len'=>32,'help'=>'支付宝开放平台应用的 APPID，应用要开通「转账到支付宝账户」产品'],
                    ['key'=>'app_private_key','label'=>'应用私钥','type'=>'secret','max_len'=>4096,'help'=>'用支付宝密钥工具生成的 RSA2 应用私钥，粘贴一整行即可'],
                    ['key'=>'app_cert','label'=>'应用公钥证书','type'=>'textarea','max_len'=>10000,'help'=>'appCertPublicKey_APPID.crt 的全部内容'],
                    ['key'=>'alipay_cert','label'=>'支付宝公钥证书','type'=>'textarea','max_len'=>10000,'help'=>'alipayCertPublicKey_RSA2.crt 的全部内容'],
                    ['key'=>'root_cert','label'=>'支付宝根证书','type'=>'textarea','max_len'=>20000,'help'=>'alipayRootCert.crt 的全部内容'],
                    ['key'=>'order_title','label'=>'转账标题','type'=>'text','max_len'=>30,'default'=>'亲点提现','help'=>'收款人在支付宝账单里看到的标题'],
                ],
            ]],
            'order'=>['订单相关设置',[
                '配送模式'=>[
                    //2026-11-19 顾客端 api cls_qindian::deliveryStart() 读取；商户的「配送前可自取」(qd_shop.early_pickup) 在编辑商户里打开
                    ['key'=>'delivery_start','label'=>'外卖每天开始配送时间','type'=>'time','default'=>'07:30','help'=>'这之前外卖不能立即送出，只能预约这个时间以后送达。留空为不限制'],
                    ['key'=>'delivery_end','label'=>'外卖每天结束配送时间','type'=>'time','default'=>'19:40','help'=>'商户在商户后台设的自取时段只能在开始到结束这段配送时间以外（如 06:00-07:30、19:40-22:00），自取时段里小程序只能下自取单'],
                    ['key'=>'show_unpaid','label'=>'未支付的订单是否在待接单列表中显示','type'=>'radio','options'=>['1'=>'显示','0'=>'隐藏'],'default'=>'0','help'=>'仅对微信端以及APP端有效'],
                    ['key'=>'rider_auto_refresh','label'=>'配送员外卖订单是否开启自动刷新','type'=>'radio','options'=>self::YES_NO,'default'=>'1'],
                    ['key'=>'preorder_notify','label'=>'预订单是否自动通知配送员','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'notify_store_on_take','label'=>'配送员接单后是否通知商户','type'=>'radio','options'=>['1'=>'通知','0'=>'不通知'],'default'=>'1'],
                    ['key'=>'dispatch_mode','label'=>'外卖单派单模式','type'=>'radio','options'=>['grab'=>'抢单模式','admin'=>'管理员派单','system'=>'系统分配'],'default'=>'grab','help'=>'仅对平台配送订单有效'],
                    ['key'=>'dispatch_flow','label'=>'派单流转规则','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                    ['key'=>'allow_grab_when_assign','label'=>'管理员派单/系统分配是否允许配送员抢单','type'=>'radio','options'=>self::YES_NO,'default'=>'1'],
                ],
                '自动完成(分钟，0为不自动完成)'=>[
                    ['key'=>'auto_finish_unmade','label'=>'未出餐是否自动完成','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'takeout_auto_finish','label'=>'外卖订单自动完成','type'=>'number','min'=>0,'max'=>100000,'unit'=>'分钟','default'=>'0','help'=>'骑手取餐（配送中）后多少分钟自动送达完成；「未出餐是否自动完成」选是时，还没取餐的从商家接单起算；0 为不自动完成'],
                    ['key'=>'dinein_auto_finish','label'=>'店内订单自动完成','type'=>'number','min'=>0,'max'=>100000,'unit'=>'分钟','default'=>'0','help'=>'仅限商家已接单的订单'],
                ],
                '退款与打印'=>[
                    ['key'=>'allow_refund','label'=>'是否允许消费者申请退款','type'=>'radio','options'=>self::YES_NO,'default'=>'1'],
                    //2026-11-16 定时任务 tools/cron_auto_finish.php 每分钟检查，见 cls_account::autoRefund()
                    ['key'=>'refund_auto_agree','label'=>'顾客申请退款后商家多久不处理自动退款','type'=>'number','min'=>0,'max'=>1440,'unit'=>'分钟','default'=>'10','help'=>'超时没同意也没拒绝的，系统按顾客申请的金额自动同意并原路退款（只限微信支付，已分账的从商户余额扣回）；0 为不自动退款'],
                    ['key'=>'print_on_cancel','label'=>'商家/系统/顾客取消订单是否打印订单','type'=>'radio','options'=>self::YES_NO,'default'=>'0','help'=>'需要门店配置了打印机'],
                    ['key'=>'print_on_user_cancel','label'=>'顾客申请取消订单是否打印订单','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'store_can_finish','label'=>'平台配送是否允许商户完成订单','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                ],
                '高级设置'=>[
                    ['key'=>'dispatch_sort','label'=>'订单调度页配送员排序','type'=>'radio','options'=>['id'=>'配送员编号倒序','distance'=>'配送员距离门店的距离排序'],'default'=>'id'],
                    ['key'=>'grab_show_address','label'=>'待抢订单列表是否显示收货地址','type'=>'radio','options'=>self::YES_NO,'default'=>'1','help'=>'只针对配送员手中没有订单、接新的一单时生效，防止挑单'],
                    ['key'=>'grab_list_limit','label'=>'待抢订单最多显示','type'=>'number','min'=>0,'max'=>1000,'unit'=>'单','default'=>'0','help'=>'0为不限制'],
                ],
            ]],
            'store_app'=>['商户APP设置',[
                '联系方式'=>[
                    ['key'=>'service_phone','label'=>'客服电话号码','type'=>'text','max_len'=>20],
                    ['key'=>'wecom_qrcode','label'=>'企业微信二维码','type'=>'url'],
                    ['key'=>'mp_qrcode','label'=>'公众号二维码','type'=>'url'],
                ],
            ]],
            'webhook'=>['消息推送',[
                '企业微信群机器人 Webhook'=>[
                    ['key'=>'join_webhook','label'=>'入驻申请通知 Webhook 地址','type'=>'url','prefix'=>'https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=',
                        'help'=>'商户、骑手提交入驻/注册申请时发送通知。获取方式：企业微信群聊右上角"..." → 添加群机器人 → 复制 Webhook 地址'],
                ],
            ]],
            'start1'=>['启动页1',$this->startPage()],
            'start2'=>['启动页2',$this->startPage()],
            //---- 应用插件(设置类) ----
            'errand_config'=>['跑腿设置',[
                '基础设置'=>[
                    ['key'=>'status','label'=>'跑腿状态','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                    ['key'=>'close_reason','label'=>'关闭跑腿原因','type'=>'text','max_len'=>100],
                    ['key'=>'center','label'=>'跑腿中心点(经度,纬度)','type'=>'text','max_len'=>50,'help'=>'如 126.6389,45.7569'],
                    ['key'=>'radius','label'=>'跑腿服务半径','type'=>'number','min'=>0,'max'=>500,'step'=>'0.01','unit'=>'KM','default'=>'5'],
                    ['key'=>'city','label'=>'跑腿服务城市(市)','type'=>'text','max_len'=>50,'help'=>'用户搜索地址时只返回该市内的地址；县城填所属的市'],
                    ['key'=>'phone','label'=>'客服电话','type'=>'text','max_len'=>20],
                    ['key'=>'need_code','label'=>'送达后是否要向顾客获取收货码','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                ],
            ]],
            'cut_time_config'=>['截单时间设置',[
                '设置'=>[
                    ['key'=>'enabled','label'=>'开关','type'=>'radio','options'=>['1'=>'开','0'=>'关'],'default'=>'0'],
                    ['key'=>'days_ahead','label'=>'可提前几天下单','type'=>'number','min'=>0,'max'=>30,'unit'=>'天','default'=>'0'],
                    ['key'=>'exclude_stores','label'=>'不参与的商户','type'=>'ids','default'=>[]],
                ],
            ]],
            'deposit_config'=>['骑手保证金',[
                '设置'=>[
                    ['key'=>'enabled','label'=>'状态','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                    ['key'=>'min_threshold','label'=>'最低阀值','type'=>'number','min'=>0,'max'=>100000,'step'=>'0.01','unit'=>'元','default'=>'0','help'=>'保证金低于该值的骑手不能接单'],
                ],
            ]],
            'team_reward'=>['骑手团长奖励设置',[
                '设置'=>[
                    ['key'=>'leader_id','label'=>'骑手团长(配送员ID)','type'=>'number','min'=>0,'max'=>2000000000,'default'=>'0'],
                    ['key'=>'start_date','label'=>'开始日期','type'=>'date'],
                    ['key'=>'cycle','label'=>'结算周期','type'=>'radio','options'=>['day'=>'每天','week'=>'每周','month'=>'每月'],'default'=>'week'],
                    ['key'=>'reward','label'=>'每单奖励','type'=>'number','min'=>0,'max'=>1000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'exclude','label'=>'除外配送员','type'=>'ids','default'=>[]],
                ],
            ]],
            'multi_cart'=>['统一购物车',[
                '基础设置'=>[
                    ['key'=>'merge_pay','label'=>'多商户合并结算','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                    ['key'=>'merge_delivery','label'=>'配送订单合并','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                ],
                '抢单接单设置'=>[
                    ['key'=>'grab','label'=>'抢单设置','type'=>'radio','options'=>['together'=>'一起抢','single'=>'单独抢'],'default'=>'together'],
                    ['key'=>'pickup','label'=>'取货设置','type'=>'radio','options'=>['together'=>'一起取','single'=>'单独取'],'default'=>'single'],
                    ['key'=>'deliver','label'=>'送达设置','type'=>'radio','options'=>['together'=>'一起送达','single'=>'单独送达'],'default'=>'together'],
                ],
            ]],
            'seckill_config'=>['商品秒杀设置',[
                '设置'=>[
                    ['key'=>'enabled','label'=>'秒杀活动总开关','type'=>'radio','options'=>['1'=>'已开启','0'=>'已关闭'],'default'=>'0'],
                ],
            ]],
            'tc_circle'=>['圈子信息设置',[
                '圈子'=>[
                    ['key'=>'name','label'=>'圈子名称','type'=>'text','max_len'=>50],
                    ['key'=>'logo','label'=>'圈子logo','type'=>'url'],
                    ['key'=>'intro','label'=>'圈子简介','type'=>'textarea','max_len'=>500],
                    ['key'=>'post_audit','label'=>'发帖是否需要审核','type'=>'radio','options'=>self::YES_NO,'default'=>'1'],
                    ['key'=>'nav_icons','label'=>'圈子导航图标','type'=>'lines','default'=>[],'help'=>'每行一个图标地址'],
                ],
            ]],
            'recharge_config'=>['余额平台连锁 - 充值设置',[
                '充值'=>[
                    ['key'=>'mode','label'=>'是否开启','type'=>'radio','options'=>['0'=>'关闭','agent'=>'平台模式','store'=>'商户模式'],'default'=>'0'],
                    ['key'=>'custom_amount','label'=>'是否开启自定义充值金额','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'refundable','label'=>'是否可退款','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'pay_methods','label'=>'支付方式','type'=>'checks','options'=>['helipay'=>'合利宝','wechat'=>'微信','alipay'=>'支付宝'],'default'=>['helipay']],
                    ['key'=>'min_amount','label'=>'自定义最低充值金额','type'=>'number','min'=>0,'max'=>100000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                ],
            ]],
            'replace_purchase'=>['代客下单设置',[
                '设置'=>[
                    ['key'=>'auto_accept','label'=>'自动接单','type'=>'radio','options'=>self::ON_OFF,'default'=>'0','help'=>'开启后，代客下单创建订单时将自动接单'],
                ],
            ]],
            'md_config'=>['多段配送 - 基础设置',[
                '基础设置'=>[
                    ['key'=>'enabled','label'=>'是否启用集中配送模式','type'=>'radio','options'=>self::ON_OFF,'default'=>'0','help'=>'开启后配送员可在骑手端APP进行扫码、录码、中转、送达等操作'],
                    ['key'=>'auto_confirm','label'=>'是否开启自动确认','type'=>'radio','options'=>self::ON_OFF,'default'=>'0','help'=>'开启后订单进入中转站无需分拣员确认，末端骑手可自主收单'],
                    ['key'=>'time_ranges','label'=>'集中配送时间段','type'=>'ranges','default'=>[],'help'=>'不设置时段默认全天开启'],
                ],
            ]],
            'keloop'=>['快跑者设置',[
                '设置'=>[
                    ['key'=>'enabled','label'=>'开关','type'=>'radio','options'=>['1'=>'开','0'=>'关'],'default'=>'0'],
                    ['key'=>'send_by','label'=>'发单对象','type'=>'radio','options'=>['platform'=>'平台','store'=>'商户'],'default'=>'platform'],
                    ['key'=>'dev_key','label'=>'开发者密钥','type'=>'secret'],
                    ['key'=>'sign_key','label'=>'签名密钥','type'=>'secret'],
                    ['key'=>'team_token','label'=>'团队token','type'=>'secret'],
                    ['key'=>'exclude_stores','label'=>'不参与的商户','type'=>'ids','default'=>[]],
                    ['key'=>'self_send_stores','label'=>'自行发单的商户','type'=>'ids','default'=>[]],
                ],
            ]],
            'weather'=>['天气设置',[
                '特殊天气'=>[
                    ['key'=>'enabled','label'=>'开启特殊天气模式','type'=>'radio','options'=>self::ON_OFF,'default'=>'0','help'=>'开启后按下面的规则调整配送费和预计送达时间'],
                    ['key'=>'weather','label'=>'当前天气','type'=>'radio','options'=>['rain'=>'雨天','snow'=>'雪天','storm'=>'恶劣天气','hot'=>'高温'],'default'=>'rain'],
                    ['key'=>'extra_fee','label'=>'配送费加价(每单)','type'=>'number','min'=>0,'max'=>100,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'rider_extra','label'=>'骑手额外补贴(每单)','type'=>'number','min'=>0,'max'=>100,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'extra_minutes','label'=>'预计送达时间延长','type'=>'number','min'=>0,'max'=>240,'unit'=>'分钟','default'=>'0'],
                    ['key'=>'notice','label'=>'顾客端提示语','type'=>'text','max_len'=>100],
                ],
            ]],
            'international'=>['国际化设置',[
                '基本设置'=>[
                    ['key'=>'enabled','label'=>'是否启用','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'google_map','label'=>'是否启用谷歌地图','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'google_key','label'=>'谷歌地图key','type'=>'secret'],
                    ['key'=>'language','label'=>'默认语言','type'=>'text','max_len'=>20,'help'=>'如 zh-CN、en'],
                    ['key'=>'currency','label'=>'默认货币符号','type'=>'text','max_len'=>10],
                ],
                '阿里云国际站短信'=>[
                    ['key'=>'aliyun_key','label'=>'AppKey','type'=>'text','max_len'=>128],
                    ['key'=>'aliyun_secret','label'=>'AppSecret','type'=>'secret'],
                    ['key'=>'sms_tpl','label'=>'短信模板','type'=>'text','max_len'=>255,'help'=>'验证码用 ${code} 代替'],
                ],
                'Stripe'=>[
                    ['key'=>'stripe_key','label'=>'stripe_key','type'=>'text','max_len'=>255],
                    ['key'=>'stripe_secret','label'=>'stripe_secret','type'=>'secret'],
                    ['key'=>'stripe_webhook_secret','label'=>'stripe_webhook_secret','type'=>'secret'],
                    ['key'=>'stripe_currency','label'=>'stripe_currency','type'=>'text','max_len'=>10],
                ],
            ]],
            'third_dada'=>['达达快送',$this->thirdDelivery()],
            'third_sf'=>['顺丰同城',$this->thirdDelivery()],
            'third_fengniao'=>['蜂鸟配送',$this->thirdDelivery()],
            'third_uupt'=>['UU跑腿',$this->thirdDelivery()],
            'third_maiyatian'=>['麦芽田',$this->thirdDelivery()],
            'third_qingyun'=>['青云聚信',$this->thirdDelivery()],
            'service'=>['客服设置',[
                '客服'=>[
                    ['key'=>'channels','label'=>'开启客服','type'=>'checks','options'=>['wxapp'=>'小程序客服','wecom'=>'企业微信客服','phone'=>'电话客服','wechat'=>'微信客服'],'default'=>[]],
                    ['key'=>'float_button','label'=>'首页悬浮按钮是否显示','type'=>'radio','options'=>self::SHOW_HIDE,'default'=>'0'],
                    ['key'=>'icon','label'=>'客服按钮图标','type'=>'url'],
                    ['key'=>'contact','label'=>'联系方式','type'=>'text','max_len'=>100],
                    ['key'=>'alipay_scene','label'=>'支付宝客服scene','type'=>'text','max_len'=>100],
                    ['key'=>'alipay_tnt_inst_id','label'=>'支付宝客服tnt-inst-id','type'=>'text','max_len'=>100],
                ],
            ]],
        ];
    }

    /**
     * 批量设置的分组：target => 分组 key => [标题, 字段]
     * @return array
     */
    public function batch(): array
    {
        return [
            'store'=>[
                'delivery_way'=>['配送方式设置',[
                    ['key'=>'delivery_way','label'=>'配送方式','type'=>'radio','options'=>['rider'=>'仅支持骑手配送','pickup'=>'仅支持到店自提','both'=>'骑手配送、到店自提都支持'],'default'=>'rider','help'=>'商家自提地址为门店信息里的地址'],
                    ['key'=>'pay_methods','label'=>'支付方式','type'=>'checks','options'=>['wechat'=>'微信','alipay'=>'支付宝','balance'=>'余额支付','brand_balance'=>'品牌余额'],'default'=>['wechat','alipay']],
                    ['key'=>'store_set_sales','label'=>'是否允许商家自己设置商品已售份数','type'=>'radio','options'=>self::ALLOW,'default'=>'0'],
                    ['key'=>'store_audit_comment','label'=>'是否允许商家审核顾客评价','type'=>'radio','options'=>self::ALLOW,'default'=>'0','help'=>'设置为不允许后，顾客评价直接审核通过'],
                ]],
                'accept'=>['商户接单设置',[
                    ['key'=>'auto_accept','label'=>'支付后自动接单','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                    ['key'=>'auto_notify','label'=>'接单后自动通知配送员配送','type'=>'radio','options'=>self::ON_OFF,'default'=>'0','help'=>'仅对外卖订单有效'],
                    ['key'=>'notify_after','label'=>'接单后多少分钟通知骑手','type'=>'number','min'=>0,'max'=>600,'unit'=>'分钟','default'=>'0'],
                ]],
                'delivery_fee'=>['配送模式设置',[
                    ['key'=>'delivery_mode','label'=>'配送模式','type'=>'radio','options'=>['1'=>'平台配送员','2'=>'店内配送员'],'default'=>'1','col'=>'delivery_mode'],
                    ['key'=>'min_price','label'=>'起送价','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'free_over','label'=>'满多少免配送费','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0','help'=>'0为不免'],
                    ['key'=>'free_bearer','label'=>'满金额免配送费由谁承担','type'=>'radio','options'=>['platform'=>'平台','store'=>'商家'],'default'=>'platform'],
                    ['key'=>'store_extra_fee','label'=>'商家额外承担配送费(每单)','type'=>'number','min'=>0,'max'=>1000,'step'=>'0.01','unit'=>'元','default'=>'0','help'=>'从商家利润中扣除，进入平台收益'],
                    ['key'=>'rider_subsidy','label'=>'平台额外补贴配送员(每单)','type'=>'number','min'=>0,'max'=>1000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                ]],
                'commission'=>['商户佣金计算方式(外卖单)',[
                    ['key'=>'commission_type','label'=>'佣金计算方式','type'=>'radio','options'=>['percent'=>'订单百分比抽成','fixed'=>'固定抽成'],'default'=>'percent'],
                    ['key'=>'commission_items','label'=>'抽成项目','type'=>'checks','options'=>['goods'=>'商品费用','box'=>'餐盒费','pack'=>'包装费','delivery'=>'配送费(仅限店内配送模式)'],'default'=>['goods']],
                    ['key'=>'commission_rate','label'=>'抽成比例 / 固定金额','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','default'=>'0','help'=>'百分比抽成填 %，固定抽成填每单金额(元)'],
                    ['key'=>'commission_min','label'=>'最低抽成金额','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                ]],
                'cash'=>['商户账户提现设置',[
                    ['key'=>'cash_min','label'=>'最低提现金额','type'=>'number','min'=>0,'max'=>100000,'unit'=>'元','default'=>'1','col'=>'cash_min'],
                    ['key'=>'cash_fee_rate','label'=>'提现费率','type'=>'number','min'=>0,'max'=>100,'step'=>'0.01','unit'=>'%','default'=>'0','col'=>'cash_fee_rate'],
                    ['key'=>'cash_fee_min','label'=>'提现费用最低','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'cash_fee_max','label'=>'提现费用最高','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0','help'=>'0 表示不限制'],
                    ['key'=>'cash_cycle_days','label'=>'提现周期','type'=>'number','min'=>0,'max'=>365,'unit'=>'天','default'=>'0','col'=>'cash_cycle_days','help'=>'0 表示不限制'],
                ]],
                'permission'=>['商户权限设置',[
                    ['key'=>'can_edit_name','label'=>'商家是否能修改门店名称','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                    ['key'=>'can_edit_hours','label'=>'商家是否能修改营业时间','type'=>'radio','options'=>self::YES_NO,'default'=>'1'],
                    ['key'=>'can_edit_delivery','label'=>'商家是否能修改配送方式','type'=>'radio','options'=>self::YES_NO,'default'=>'0'],
                ]],
                'paybill'=>['买单设置',[
                    ['key'=>'paybill_enable','label'=>'是否开启买单','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                    ['key'=>'paybill_cross_day_refund','label'=>'买单订单是否支持跨天退款','type'=>'radio','options'=>['1'=>'支持','0'=>'不支持'],'default'=>'0'],
                ]],
            ],
            'deliveryer'=>[
                'delivery'=>['骑手配送设置',[
                    ['key'=>'allow_cancel','label'=>'是否允许配送员取消订单(外卖单)','type'=>'radio','options'=>['1'=>'允许','0'=>'禁止'],'default'=>'0'],
                    ['key'=>'allow_transfer','label'=>'是否允许配送员转单(外卖单)','type'=>'radio','options'=>['1'=>'允许','0'=>'禁止'],'default'=>'0'],
                    ['key'=>'grab_interval','label'=>'抢单时间间隔','type'=>'number','min'=>0,'max'=>3600,'unit'=>'秒','default'=>'0'],
                    ['key'=>'transfer_limit','label'=>'每天最多可转(外卖单)','type'=>'number','min'=>0,'max'=>1000,'unit'=>'单','default'=>'0','help'=>'0为不限制'],
                    ['key'=>'takeout_limit','label'=>'最多可抢(外卖单)','type'=>'number','min'=>0,'max'=>1000,'unit'=>'单','default'=>'0','col'=>'takeout_limit','help'=>'0为不限制；平台调度分配不受限制'],
                    ['key'=>'errand_limit','label'=>'最多可抢(跑腿单)','type'=>'number','min'=>0,'max'=>1000,'unit'=>'单','default'=>'0','col'=>'errand_limit'],
                ]],
                'fee'=>['平台给配送员每单支付金额(外卖单)',[
                    ['key'=>'fee_mode','label'=>'计算方式','type'=>'radio','options'=>['fixed'=>'每单固定','delivery_percent'=>'按订单配送费提成','order_percent'=>'按订单金额提成'],'default'=>'delivery_percent'],
                    ['key'=>'fee_value','label'=>'金额 / 比例','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','default'=>'100','help'=>'每单固定填元，提成填 %；配送费归骑手就是按订单配送费提成 100%'],
                ]],
                'cash'=>['配送员提现设置',[
                    ['key'=>'cash_audit','label'=>'提现到账周期','type'=>'radio','options'=>['audit'=>'管理员审核','instant'=>'极速到账'],'default'=>'audit'],
                    ['key'=>'cash_min','label'=>'最低提现金额','type'=>'number','min'=>0,'max'=>100000,'unit'=>'元','default'=>'0'],
                    ['key'=>'cash_fee_rate','label'=>'提现费率','type'=>'number','min'=>0,'max'=>100,'step'=>'0.01','unit'=>'%','default'=>'0'],
                    ['key'=>'cash_fee_min','label'=>'提现费用最低','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'cash_fee_max','label'=>'提现费用最高','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0','help'=>'0 表示不限制'],
                ]],
            ],
        ];
    }

    /**
     * 第三方配送平台的通用配置(只保存参数，下单接口另行对接)
     */
    private function thirdDelivery(): array
    {
        return [
            '平台配置'=>[
                ['key'=>'enabled','label'=>'开关','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                ['key'=>'sandbox','label'=>'开发(联调)环境','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                ['key'=>'auto_send','label'=>'自动发单','type'=>'radio','options'=>self::ON_OFF,'default'=>'0'],
                ['key'=>'app_key','label'=>'app_key','type'=>'text','max_len'=>128],
                ['key'=>'app_secret','label'=>'app_secret','type'=>'secret'],
                ['key'=>'merchant_no','label'=>'商户编号','type'=>'text','max_len'=>64],
                ['key'=>'test_merchant_no','label'=>'联调商户编号','type'=>'text','max_len'=>64],
                ['key'=>'test_shop_no','label'=>'联调门店编号','type'=>'text','max_len'=>64],
                ['key'=>'goods_type','label'=>'商品类型','type'=>'text','max_len'=>32],
            ],
            '参与范围'=>[
                ['key'=>'stores','label'=>'参与的商户','type'=>'ids','default'=>[],'help'=>'填门店 ID，逗号分隔；留空表示所有商户都不参与'],
            ],
        ];
    }

    private function startPage(): array
    {
        return ['启动图'=>[
            ['key'=>'name','label'=>'启动图名称','type'=>'text','max_len'=>50],
            ['key'=>'enabled','label'=>'启用启动图','type'=>'radio','options'=>['1'=>'启用','0'=>'不启用'],'default'=>'0'],
            ['key'=>'fullscreen','label'=>'全屏启动图','type'=>'radio','options'=>['1'=>'启用','0'=>'不启用'],'default'=>'0'],
            ['key'=>'show_mode','label'=>'启动图显示时机','type'=>'radio','options'=>['every'=>'每次显示','interval'=>'间隔时间显示'],'default'=>'every'],
            ['key'=>'interval_hours','label'=>'间隔时间','type'=>'number','min'=>0,'max'=>720,'unit'=>'小时','default'=>'24','help'=>'选择"间隔时间显示"时生效'],
            ['key'=>'images','label'=>'轮播图地址','type'=>'lines','default'=>[],'help'=>'每行一个图片地址，多个将以轮播图形式展现；建议尺寸 500×700'],
        ]];
    }

    /**
     * 读取一个设置页的值(缺的字段用默认值补上)
     * @param cls_postgresql $db
     * @param string $page
     * @return array
     */
    public function get(cls_postgresql $db, string $page): array
    {
        $q = $db->query('select value from qd_setting where key='.$db->quote($page));
        $raw = $q && pg_num_rows($q) ? pg_fetch_result($q,0,0) : false;
        $saved = is_string($raw) ? json_decode($raw,true) : null;
        $values = [];
        foreach ($this->fields($page) as $f){
            $values[$f['key']] = is_array($saved) && array_key_exists($f['key'],$saved) ? $saved[$f['key']] : ($f['default'] ?? '');
        }
        return $values;
    }

    /**
     * 商户默认配置的当前值(字段同商户批量设置，没保存过的用字段默认值)
     * @param cls_postgresql $db
     * @return array
     */
    public function storeDefault(cls_postgresql $db): array
    {
        $q = $db->query("select value from qd_setting where key='store_default'");
        $raw = $q && pg_num_rows($q) ? pg_fetch_result($q,0,0) : false;
        $saved = is_string($raw) ? (json_decode($raw,true) ?: []) : [];
        $values = [];
        foreach ($this->batch()['store'] as [$title,$fields]){
            foreach ($fields as $f){
                $values[$f['key']] = $saved[$f['key']] ?? ($f['default'] ?? '');
            }
        }
        return $values;
    }

    /**
     * 新门店套用商户默认配置(所有分组)
     * @param cls_postgresql $db
     * @param int $storeId
     */
    public function applyStoreDefault(cls_postgresql $db, int $storeId): void
    {
        $values = $this->storeDefault($db);
        foreach ($this->batch()['store'] as [$title,$fields]){
            $this->apply($db,'store',$fields,$values,"where id=$storeId");
        }
    }

    /**
     * 保存一个设置页(整页覆盖)
     */
    public function save(cls_postgresql $db, string $page, array $values): bool
    {
        $json = $db->quote(json_encode($values,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        return (bool)$db->query('insert into qd_setting (key,value,updated_at) values ('.$db->quote($page).",$json,now())
            on conflict (key) do update set value=excluded.value,updated_at=now()");
    }

    /**
     * 某页(或批量分组)的全部字段
     */
    public function fields(string $page): array
    {
        $all = [];
        foreach ($this->pages()[$page][1] ?? [] as $fields){
            array_push($all,...$fields);
        }
        return $all;
    }

    /**
     * 按字段声明校验并整理提交的数据
     * @param array $fields
     * @param array $post
     * @param array $old 已保存的值，secret 字段留空时沿用
     * @return array [整理后的值, 错误信息(空串表示通过)]
     */
    public function clean(array $fields, array $post, array $old = []): array
    {
        $out = [];
        foreach ($fields as $f){
            $label = $f['label'];
            $v = $post[$f['key']] ?? null;
            switch ($f['type']){
                case 'radio':
                    $v = is_string($v) ? $v : (string)($f['default'] ?? '');
                    if(!array_key_exists($v,$f['options'])){
                        return [[],"「{$label}」的值不正确"];
                    }
                    break;
                case 'checks':
                    $v = is_array($v) ? array_values(array_intersect(array_map('strval',array_keys($f['options'])),array_filter($v,'is_string'))) : [];
                    break;
                case 'number':
                    $v = is_string($v) && trim($v) !== '' ? trim($v) : (string)($f['default'] ?? '0');
                    $decimal = ($f['step'] ?? '1') !== '1';
                    if(!preg_match($decimal ? '/^\d{1,9}(\.\d{1,2})?$/' : '/^\d{1,9}$/',$v)){
                        return [[],"「{$label}」应为".($decimal ? '最多两位小数的数字' : '整数')];
                    }
                    if((float)$v < ($f['min'] ?? 0) || (isset($f['max']) && (float)$v > $f['max'])){
                        return [[],"「{$label}」应在 ".($f['min'] ?? 0).' 到 '.($f['max'] ?? '').' 之间'];
                    }
                    break;
                case 'text':
                    $v = is_string($v) ? mb_substr(trim($v),0,$f['max_len'] ?? 255) : '';
                    if(!empty($f['required']) && $v === ''){
                        return [[],"请填写「{$label}」"];
                    }
                    break;
                case 'url':
                    $v = is_string($v) ? trim($v) : '';
                    if($v !== '' && (mb_strlen($v) > 500 || !preg_match('#^(https?://|/)[^\s"<>]*$#',$v))){
                        return [[],"「{$label}」需以 http(s):// 或 / 开头"];
                    }
                    if($v !== '' && isset($f['prefix']) && !str_starts_with($v,$f['prefix'])){
                        return [[],"「{$label}」必须以 {$f['prefix']} 开头"];
                    }
                    break;
                case 'time':
                    $v = is_string($v) ? trim($v) : '';
                    if($v !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$v)){
                        return [[],"「{$label}」应为 时:分，如 18:30"];
                    }
                    break;
                case 'date':
                    $v = is_string($v) ? trim($v) : '';
                    if($v !== '' && !$this->isDate($v)){
                        return [[],"「{$label}」应为日期，如 2026-01-31"];
                    }
                    break;
                case 'datetime':
                    $v = is_string($v) ? trim($v) : '';
                    if($v === ''){
                        $v = null;
                        break;
                    }
                    $t = DateTime::createFromFormat('Y-m-d\TH:i',$v) ?: DateTime::createFromFormat('Y-m-d H:i:s',$v);
                    if(!$t){
                        return [[],"「{$label}」时间格式不正确"];
                    }
                    $v = $t->format('Y-m-d H:i:s');
                    break;
                case 'ids':
                    $v = is_string($v) ? array_values(array_unique(array_filter(array_map('intval',preg_split('/[\s,，]+/',$v)),fn($i)=>$i>0))) : [];
                    if(count($v) > 500){
                        return [[],"「{$label}」最多 500 个"];
                    }
                    break;
                case 'ref':
                    $v = is_string($v) && preg_match('/^\d{1,10}$/',$v) ? (int)$v : 0;
                    if(!empty($f['required']) && $v === 0){
                        return [[],"请选择「{$label}」"];
                    }
                    break;
                case 'textarea':
                    $v = is_string($v) ? mb_substr(trim(str_replace("\r\n","\n",$v)),0,$f['max_len'] ?? 2000) : '';
                    if(!empty($f['required']) && $v === ''){
                        return [[],"请填写「{$label}」"];
                    }
                    break;
                case 'ranges':
                    $lines = is_string($v) ? array_values(array_filter(array_map('trim',explode("\n",$v)),fn($l)=>$l!=='')) : [];
                    foreach ($lines as $l){
                        if(!preg_match('/^(([01]\d|2[0-3]):[0-5]\d)-(([01]\d|2[0-3]):[0-5]\d)$/',$l,$m) || $m[3] <= $m[1]){
                            return [[],"「{$label}」每行应为 开始-结束，如 11:00-13:30，且结束晚于开始"];
                        }
                    }
                    if(count($lines) > 24){
                        return [[],"「{$label}」最多 24 个时间段"];
                    }
                    $v = $lines;
                    break;
                case 'secret':
                    $v = is_string($v) ? trim($v) : '';
                    if($v === ''){
                        $v = (string)($old[$f['key']] ?? '');
                    }
                    $v = mb_substr($v,0,$f['max_len'] ?? 255);
                    break;
                case 'lines':
                    $lines = is_string($v) ? array_values(array_filter(array_map('trim',explode("\n",$v)),fn($l)=>$l!=='')) : [];
                    foreach ($lines as $l){
                        if(mb_strlen($l) > 500 || !preg_match('#^(https?://|/)[^\s"<>]*$#',$l)){
                            return [[],"「{$label}」每行需以 http(s):// 或 / 开头"];
                        }
                    }
                    if(count($lines) > 20){
                        return [[],"「{$label}」最多 20 个"];
                    }
                    $v = $lines;
                    break;
            }
            $out[$f['key']] = $v;
        }
        return [$out,''];
    }

    private function isDate(string $d): bool
    {
        $t = DateTime::createFromFormat('!Y-m-d',$d);
        return $t && $t->format('Y-m-d') === $d;
    }

    /**
     * 批量同步：有 col 的字段写列，其余合并进 settings(jsonb)
     * @param cls_postgresql $db
     * @param string $target store|deliveryer
     * @param array $fields 该分组的字段声明
     * @param array $values clean() 后的值
     * @param string $where 已拼好的 where 子句(调用方保证安全)
     * @return int 受影响的行数
     */
    public function apply(cls_postgresql $db, string $target, array $fields, array $values, string $where): int
    {
        $table = ['store'=>'qd_store','deliveryer'=>'qd_deliveryer'][$target] ?? null;
        if(!$table){
            return 0;
        }
        if($target === 'store'){
            //qd_store 是 qd_shop 的扩展表(同 id)，先给还没有扩展记录的店铺补上，保证"同步到所有商户"覆盖全部店铺
            $db->query('insert into qd_store (id,status) select id,1 from qd_shop on conflict (id) do nothing');
        }
        $set = [];
        $shopSet = [];
        $json = [];
        foreach ($fields as $f){
            $v = $values[$f['key']];
            if(isset($f['shop_col']) && $target === 'store'){
                //写顾客端 qd_shop：金额按分存
                $shopSet[] = $f['shop_col'].'='.(int)round((float)$v * 100);
            }elseif(isset($f['col'])){
                //col 是代码里声明的列名，值都已经过 clean() 校验
                $set[] = $f['col'].'='.$db->quote((string)$v);
            }else{
                $json[$f['key']] = $v;
            }
        }
        if($json){
            $set[] = 'settings=settings || '.$db->quote(json_encode($json,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'::jsonb';
        }
        $n = 0;
        if($set){
            $q = $db->query("update $table set ".implode(',',$set)." $where");
            $n = $q ? pg_affected_rows($q) : 0;
        }
        if($shopSet){
            //$where 是扩展表上的条件，用子查询换成 qd_shop 的 id
            $q = $db->query('update qd_shop set '.implode(',',$shopSet)." where id in (select id from qd_store $where)");
            $n = max($n,$q ? pg_affected_rows($q) : 0);
        }
        return $n;
    }
}
