<?php
/**
 * 应用插件声明：列表类插件(通用增删改查) + 设置类插件(复用 cls_setting) + 应用菜单
 *
 * 列表类资源格式：
 *   'title'  页面标题        'table'  表名(不带 qd_ 前缀)
 *   'fields' 编辑字段(格式同 cls_setting，ref 字段的 options 由控制器按 'ref' 填充)
 *   'list'   列表列 key=>标题(可用 fields 里的 key，以及 id/created_at/updated_at)
 *   'search' 关键词搜索的列   'filters' 可筛选的 radio 字段
 *   'unique' 不能重复的字段   'readonly' 只读(不能增删改)   'order' 排序子句   'tree' 两级(有 parent_id)，有下级不能删
 *   ref 字段：'ref'=>表名，'ref_label'=>显示列(默认 name，配送员 realname)，'ref_top'=>只能选一级
 * 权限 key：列表类 plugin/<资源>，设置类 plugin/<设置页>
 * 2026-10-22
 */
class cls_plugin
{
    private const STATUS = ['1'=>'开启','0'=>'关闭'];

    public function __construct($params = '')
    {
    }

    /**
     * @return array
     */
    public function resources(): array
    {
        return [
            'errand_scene'=>[
                'title'=>'跑腿场景','table'=>'errand_scene','order'=>'order by sort desc,id desc','search'=>['name'],
                'fields'=>[
                    ['key'=>'name','label'=>'场景名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'icon','label'=>'图标','type'=>'url'],
                    ['key'=>'sort','label'=>'排序','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                ],
                'list'=>['icon'=>'图标','sort'=>'排序','name'=>'场景名称','created_at'=>'创建时间','updated_at'=>'最后修改时间'],
            ],
            'area'=>[
                'title'=>'指定区域','table'=>'area','tree'=>true,'order'=>'order by (case when parent_id=0 then id else parent_id end),parent_id<>0,sort desc,id','search'=>['name'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'parent_id','label'=>'上级区域','type'=>'ref','ref'=>'area','ref_top'=>true],
                    ['key'=>'name','label'=>'区域名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'sort','label'=>'排序','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                    ['key'=>'is_show','label'=>'是否显示','type'=>'radio','options'=>['1'=>'显示','0'=>'隐藏'],'default'=>'1'],
                    ['key'=>'use_for_address','label'=>'是否为用户设置地址经纬度','type'=>'radio','options'=>['1'=>'是','0'=>'否'],'default'=>'0'],
                    ['key'=>'status','label'=>'区域状态','type'=>'radio','options'=>['1'=>'启用','0'=>'未启用'],'default'=>'1'],
                ],
                'list'=>['name'=>'区域名称','parent_id'=>'上级区域','sort'=>'排序','is_show'=>'是否显示','use_for_address'=>'用户地址经纬度','status'=>'状态'],
            ],
            'cut_time'=>[
                'title'=>'截单时间','table'=>'cut_time','order'=>'order by cut_time,id','search'=>['tip'],
                'fields'=>[
                    ['key'=>'deliver_time','label'=>'预计送达时间','type'=>'time'],
                    ['key'=>'cut_time','label'=>'截单时间','type'=>'time'],
                    ['key'=>'tip','label'=>'温馨提示','type'=>'text','max_len'=>255],
                ],
                'list'=>['id'=>'ID','deliver_time'=>'预计送达时间','cut_time'=>'截单时间','tip'=>'温馨提示'],
            ],
            'auto_order'=>[
                'title'=>'骑手自动接单','table'=>'auto_order','order'=>'order by id desc',
                'fields'=>[
                    ['key'=>'store_id','label'=>'商户','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'deliveryer_id','label'=>'骑手','type'=>'ref','ref'=>'deliveryer','required'=>true],
                    ['key'=>'pickup_interval','label'=>'取货时间间隔','type'=>'number','min'=>0,'max'=>1440,'unit'=>'分钟','default'=>'0'],
                    ['key'=>'finish_interval','label'=>'完成时间间隔','type'=>'number','min'=>0,'max'=>1440,'unit'=>'分钟','default'=>'0'],
                ],
                'list'=>['store_id'=>'商户','deliveryer_id'=>'骑手','pickup_interval'=>'取货间隔(分)','finish_interval'=>'完成间隔(分)'],
            ],
            'multi_fee'=>[
                'title'=>'一单多餐费','table'=>'multi_fee','order'=>'order by id desc','unique'=>['store_id'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'store_id','label'=>'门店','type'=>'ref','ref'=>'shop','required'=>true,'help'=>'每个门店最多一个；启用后顾客下单按这里的配送费收，停用时按商户资料里的配送费收、不加叠加费'],
                    ['key'=>'base_fee','label'=>'基础配送费','type'=>'number','min'=>0,'max'=>1000,'step'=>'0.01','unit'=>'元','default'=>'2.3','help'=>'0 为免配送费，免配送费时也不加叠加费'],
                    ['key'=>'extra_fee','label'=>'叠加费','type'=>'number','min'=>0,'max'=>1000,'step'=>'0.01','unit'=>'元','default'=>'1','help'=>'按这一单收了几份餐盒费算：第 2 份餐盒费起每份加这么多（商户设了「几份内只收一份餐盒费」的，合并的那几份算一份）；没有餐盒费的单不加'],
                    ['key'=>'start_price','label'=>'起始叠加费','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'5','help'=>'2026-11-16 起不再使用（叠加改为按餐盒费份数算），保留只为兼容'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['store_id'=>'商户','base_fee'=>'基础配送费','extra_fee'=>'叠加费','start_price'=>'起始叠加费','status'=>'状态'],
            ],
            'discount'=>[
                'title'=>'全场打折','table'=>'discount','order'=>'order by id desc','unique'=>['store_id'],
                'fields'=>[
                    ['key'=>'store_id','label'=>'店铺','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'discount','label'=>'折扣','type'=>'number','min'=>0.1,'max'=>10,'step'=>'0.01','unit'=>'折','default'=>'10','help'=>'8.5 表示 8.5 折，10 表示不打折'],
                    ['key'=>'start_at','label'=>'开始时间','type'=>'datetime'],
                    ['key'=>'end_at','label'=>'结束时间','type'=>'datetime'],
                ],
                'list'=>['store_id'=>'店铺名称','discount'=>'折扣','start_at'=>'开始时间','end_at'=>'结束时间'],
            ],
            'red_packet'=>[
                'title'=>'红包','table'=>'red_packet','order'=>'order by id desc','search'=>['name'],'filters'=>['type','status'],
                'fields'=>[
                    ['key'=>'type','label'=>'红包类型','type'=>'radio','options'=>['super'=>'超级红包','share'=>'分享合成红包','luck'=>'天降红包'],'default'=>'super'],
                    ['key'=>'name','label'=>'红包名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'amount','label'=>'红包金额','type'=>'number','min'=>0.01,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'1'],
                    ['key'=>'min_order','label'=>'满多少可用','type'=>'number','min'=>0,'max'=>100000,'step'=>'0.01','unit'=>'元','default'=>'0','help'=>'0 为无门槛'],
                    ['key'=>'total','label'=>'发放数量','type'=>'number','min'=>0,'max'=>10000000,'default'=>'0','help'=>'0 为不限'],
                    ['key'=>'valid_days','label'=>'领取后有效天数','type'=>'number','min'=>1,'max'=>3650,'unit'=>'天','default'=>'7'],
                    ['key'=>'start_at','label'=>'活动开始时间','type'=>'datetime'],
                    ['key'=>'end_at','label'=>'活动结束时间','type'=>'datetime'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['id'=>'红包ID','type'=>'类型','name'=>'红包名称','amount'=>'金额','min_order'=>'门槛','total'=>'数量','status'=>'状态','created_at'=>'创建时间'],
            ],
            'meal_packet'=>[
                'title'=>'套餐红包','table'=>'meal_packet','order'=>'order by id desc','search'=>['name'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'name','label'=>'红包名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'price','label'=>'售价','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'num','label'=>'每套张数','type'=>'number','min'=>1,'max'=>100,'unit'=>'张','default'=>'1'],
                    ['key'=>'amount','label'=>'每张金额','type'=>'number','min'=>0.01,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'1'],
                    ['key'=>'min_order','label'=>'满多少可用','type'=>'number','min'=>0,'max'=>100000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'valid_days','label'=>'有效天数','type'=>'number','min'=>1,'max'=>3650,'unit'=>'天','default'=>'30'],
                    ['key'=>'status','label'=>'活动状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['name'=>'红包名称','price'=>'售价','num'=>'张数','amount'=>'每张金额','status'=>'活动状态','created_at'=>'添加时间'],
            ],
            'meal_record'=>[
                'title'=>'套餐红包购买记录','table'=>'meal_packet_record','order'=>'order by id desc','search'=>['mobile'],'readonly'=>true,
                'fields'=>[
                    ['key'=>'packet_id','label'=>'套餐','type'=>'ref','ref'=>'meal_packet'],
                    ['key'=>'mobile','label'=>'手机号','type'=>'text'],
                    ['key'=>'price','label'=>'支付金额','type'=>'number','step'=>'0.01'],
                ],
                'list'=>['id'=>'ID','packet_id'=>'套餐','mobile'=>'手机号','price'=>'支付金额','created_at'=>'购买时间'],
            ],
            'seckill'=>[
                'title'=>'秒杀活动','table'=>'seckill','order'=>'order by id desc','search'=>['name'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'name','label'=>'活动名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'start_at','label'=>'开始时间','type'=>'datetime'],
                    ['key'=>'end_at','label'=>'结束时间','type'=>'datetime'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['name'=>'活动名称','start_at'=>'开始时间','end_at'=>'结束时间','status'=>'状态'],
            ],
            'brand_store'=>[
                'title'=>'品牌连锁门店','table'=>'brand_store','order'=>'order by id desc','search'=>['brand','douyin_id'],
                'fields'=>[
                    ['key'=>'brand','label'=>'品牌','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'logo','label'=>'logo','type'=>'url'],
                    ['key'=>'store_id','label'=>'门店','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'douyin_id','label'=>'抖音商户id','type'=>'text','max_len'=>64],
                ],
                'list'=>['id'=>'ID','logo'=>'logo','brand'=>'品牌','store_id'=>'商户名称','douyin_id'=>'抖音商户id'],
            ],
            'business_time'=>[
                'title'=>'营业时间设置','table'=>'business_time','order'=>'order by store_id,start_time',
                'fields'=>[
                    ['key'=>'store_id','label'=>'门店','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'start_time','label'=>'开始时间','type'=>'time'],
                    ['key'=>'end_time','label'=>'结束时间','type'=>'time'],
                ],
                'list'=>['store_id'=>'门店','start_time'=>'开始','end_time'=>'结束'],
            ],
            //---- 投票 ----
            'vote_activity'=>[
                'title'=>'投票活动','table'=>'vote_activity','search'=>['name'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'name','label'=>'活动名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'daily_votes','label'=>'每人每日投票数','type'=>'number','min'=>1,'max'=>1000,'default'=>'1'],
                    ['key'=>'virtual_votes','label'=>'虚拟票数','type'=>'number','min'=>0,'max'=>100000000,'default'=>'0'],
                    ['key'=>'virtual_popularity','label'=>'虚拟人气','type'=>'number','min'=>0,'max'=>100000000,'default'=>'0'],
                    ['key'=>'start_at','label'=>'开始时间','type'=>'datetime'],
                    ['key'=>'end_at','label'=>'结束时间','type'=>'datetime'],
                    ['key'=>'status','label'=>'开启状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['id'=>'id','name'=>'活动名称','daily_votes'=>'每人每日投票数','virtual_votes'=>'虚拟票数','virtual_popularity'=>'虚拟人气','status'=>'开启状态'],
            ],
            'vote_group'=>[
                'title'=>'投票分组','table'=>'vote_group','order'=>'order by activity_id desc,sort desc,id',
                'fields'=>[
                    ['key'=>'activity_id','label'=>'活动','type'=>'ref','ref'=>'vote_activity','required'=>true],
                    ['key'=>'name','label'=>'分组名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'sort','label'=>'排序','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                ],
                'list'=>['activity_id'=>'活动','name'=>'分组名称','sort'=>'排序'],
            ],
            'vote_player'=>[
                'title'=>'投票选手','table'=>'vote_player','order'=>'order by votes desc,id','search'=>['name','number','college'],'filters'=>['is_show'],
                'fields'=>[
                    ['key'=>'activity_id','label'=>'活动','type'=>'ref','ref'=>'vote_activity','required'=>true],
                    ['key'=>'group_id','label'=>'分组','type'=>'ref','ref'=>'vote_group'],
                    ['key'=>'name','label'=>'选手名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'number','label'=>'选手编号','type'=>'text','max_len'=>20],
                    ['key'=>'avatar','label'=>'选手头像','type'=>'url'],
                    ['key'=>'photo','label'=>'选手照片','type'=>'url'],
                    ['key'=>'video','label'=>'选手视频','type'=>'url'],
                    ['key'=>'audio','label'=>'选手音频','type'=>'url'],
                    ['key'=>'college','label'=>'所在学院','type'=>'text','max_len'=>50],
                    ['key'=>'votes','label'=>'票数','type'=>'number','min'=>0,'max'=>100000000,'default'=>'0'],
                    ['key'=>'popularity','label'=>'人气','type'=>'number','min'=>0,'max'=>100000000,'default'=>'0'],
                    ['key'=>'is_show','label'=>'是否显示','type'=>'radio','options'=>['1'=>'显示','0'=>'隐藏'],'default'=>'1'],
                ],
                'list'=>['avatar'=>'头像','number'=>'编号','name'=>'选手名称','activity_id'=>'活动','group_id'=>'分组','college'=>'所在学院','votes'=>'票数','popularity'=>'人气','is_show'=>'是否显示'],
            ],
            'vote_gift'=>[
                'title'=>'活动礼物','table'=>'vote_gift','filters'=>['status'],
                'fields'=>[
                    ['key'=>'activity_id','label'=>'活动','type'=>'ref','ref'=>'vote_activity','required'=>true],
                    ['key'=>'name','label'=>'礼物名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'image','label'=>'礼物图片','type'=>'url'],
                    ['key'=>'price','label'=>'价格','type'=>'number','min'=>0,'max'=>100000,'step'=>'0.01','unit'=>'元','default'=>'1'],
                    ['key'=>'votes','label'=>'抵票数','type'=>'number','min'=>0,'max'=>100000,'unit'=>'票','default'=>'1'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['image'=>'图片','name'=>'礼物名称','activity_id'=>'活动','price'=>'价格','votes'=>'抵票数','status'=>'状态'],
            ],
            'vote_sponsor'=>[
                'title'=>'活动赞助商','table'=>'vote_sponsor','order'=>'order by sort desc,id desc',
                'fields'=>[
                    ['key'=>'activity_id','label'=>'活动','type'=>'ref','ref'=>'vote_activity','required'=>true],
                    ['key'=>'name','label'=>'赞助商名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'logo','label'=>'logo','type'=>'url'],
                    ['key'=>'link','label'=>'链接','type'=>'url'],
                    ['key'=>'sort','label'=>'排序','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                ],
                'list'=>['logo'=>'logo','name'=>'赞助商名称','activity_id'=>'活动','sort'=>'排序'],
            ],
            'vote_banner'=>[
                'title'=>'投票轮播','table'=>'vote_banner','order'=>'order by sort desc,id desc',
                'fields'=>[
                    ['key'=>'activity_id','label'=>'活动','type'=>'ref','ref'=>'vote_activity','required'=>true],
                    ['key'=>'image','label'=>'图片','type'=>'url'],
                    ['key'=>'link','label'=>'链接','type'=>'url'],
                    ['key'=>'sort','label'=>'排序','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                ],
                'list'=>['image'=>'图片','activity_id'=>'活动','link'=>'链接','sort'=>'排序'],
            ],
            'vote_order'=>[
                'title'=>'礼物订单','table'=>'vote_order','readonly'=>true,'search'=>['mobile'],
                'fields'=>[
                    ['key'=>'activity_id','label'=>'活动','type'=>'ref','ref'=>'vote_activity'],
                    ['key'=>'player_id','label'=>'选手','type'=>'ref','ref'=>'vote_player'],
                    ['key'=>'gift_id','label'=>'礼物','type'=>'ref','ref'=>'vote_gift'],
                    ['key'=>'mobile','label'=>'手机号','type'=>'text'],
                ],
                'list'=>['id'=>'ID','activity_id'=>'活动','player_id'=>'选手','gift_id'=>'礼物','num'=>'数量','amount'=>'金额','mobile'=>'手机号','created_at'=>'时间'],
            ],
            //---- 抽奖 ----
            'draw_activity'=>[
                'title'=>'抽奖活动','table'=>'draw_activity','search'=>['name','sponsor_name'],'filters'=>['status','drawn'],
                'fields'=>[
                    ['key'=>'name','label'=>'活动名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'sponsor_name','label'=>'赞助商名称','type'=>'text','max_len'=>50],
                    ['key'=>'sponsor_cover','label'=>'赞助商封面','type'=>'url'],
                    ['key'=>'draw_type','label'=>'开奖方式','type'=>'radio','options'=>['time'=>'定时开奖','full'=>'满人开奖','instant'=>'即抽即开'],'default'=>'time'],
                    ['key'=>'draw_at','label'=>'开奖时间','type'=>'datetime','help'=>'定时开奖时填写'],
                    ['key'=>'min_people','label'=>'满多少人开奖','type'=>'number','min'=>0,'max'=>1000000,'default'=>'0','help'=>'满人开奖时填写'],
                    ['key'=>'detail','label'=>'抽奖详情','type'=>'textarea','max_len'=>2000],
                    ['key'=>'status','label'=>'活动状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                    ['key'=>'drawn','label'=>'开奖状态','type'=>'radio','options'=>['0'=>'未开奖','1'=>'已开奖'],'default'=>'0'],
                ],
                'list'=>['id'=>'活动ID','name'=>'活动名称','sponsor_name'=>'赞助商名称','sponsor_cover'=>'赞助商封面','draw_type'=>'开奖方式','created_at'=>'创建时间','status'=>'活动状态','drawn'=>'开奖状态'],
            ],
            'draw_prize'=>[
                'title'=>'抽奖奖品','table'=>'draw_prize','order'=>'order by activity_id desc,sort desc,id','search'=>['title'],
                'fields'=>[
                    ['key'=>'activity_id','label'=>'抽奖活动','type'=>'ref','ref'=>'draw_activity','required'=>true],
                    ['key'=>'prize_type','label'=>'奖品类型','type'=>'radio','options'=>['goods'=>'实物','coupon'=>'红包','balance'=>'余额'],'default'=>'goods'],
                    ['key'=>'title','label'=>'奖品标题','type'=>'text','max_len'=>100,'required'=>true],
                    ['key'=>'num','label'=>'数量','type'=>'number','min'=>1,'max'=>1000000,'default'=>'1'],
                    ['key'=>'remain','label'=>'剩余数量','type'=>'number','min'=>0,'max'=>1000000,'default'=>'1'],
                    ['key'=>'receive_way','label'=>'领取方式','type'=>'radio','options'=>['express'=>'快递','self'=>'自提','auto'=>'自动发放'],'default'=>'express'],
                    ['key'=>'sort','label'=>'排序','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                ],
                'list'=>['id'=>'ID','activity_id'=>'抽奖活动名称','prize_type'=>'奖品类型','title'=>'奖品标题','num'=>'数量','remain'=>'剩余数量','receive_way'=>'领取方式','sort'=>'排序','created_at'=>'创建时间'],
            ],
            'draw_record'=>[
                'title'=>'抽奖记录','table'=>'draw_record','readonly'=>true,'search'=>['mobile'],
                'fields'=>[
                    ['key'=>'activity_id','label'=>'抽奖活动','type'=>'ref','ref'=>'draw_activity'],
                    ['key'=>'prize_id','label'=>'奖品','type'=>'ref','ref'=>'draw_prize','ref_label'=>'title'],
                    ['key'=>'mobile','label'=>'手机号','type'=>'text'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['0'=>'未领取','1'=>'已领取'],'default'=>'0'],
                ],
                'list'=>['id'=>'ID','activity_id'=>'抽奖活动','prize_id'=>'奖品','mobile'=>'手机号','status'=>'状态','created_at'=>'抽奖时间'],
            ],
            //---- 社区接龙 / 会员回访 / 商户额外奖励 / 商户列表广告图 ----
            'jielong'=>[
                'title'=>'接龙活动','table'=>'jielong','search'=>['name'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'store_id','label'=>'商户','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'name','label'=>'活动名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'start_at','label'=>'开始时间','type'=>'datetime'],
                    ['key'=>'end_at','label'=>'结束时间','type'=>'datetime'],
                    ['key'=>'status','label'=>'活动状态','type'=>'radio','options'=>['1'=>'开启中','0'=>'已关闭'],'default'=>'1'],
                ],
                'list'=>['id'=>'ID','name'=>'活动名称','store_id'=>'商户','start_at'=>'开始时间','end_at'=>'结束时间','status'=>'开启状态'],
            ],
            'follow_template'=>[
                'title'=>'订阅消息配置','table'=>'follow_template','search'=>['title'],
                'fields'=>[
                    ['key'=>'title','label'=>'模板标题','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'template_id','label'=>'模板ID','type'=>'text','max_len'=>64,'required'=>true],
                    ['key'=>'type','label'=>'模板类型','type'=>'radio','options'=>['order'=>'订单通知','activity'=>'活动通知','other'=>'其他'],'default'=>'order'],
                    ['key'=>'link','label'=>'跳转链接','type'=>'url'],
                ],
                'list'=>['title'=>'模板标题','template_id'=>'模板ID','type'=>'模板类型','link'=>'跳转链接','subscribers'=>'订阅人数','last_sent_at'=>'最后一次发送时间','created_at'=>'添加时间'],
            ],
            'follow_record'=>[
                'title'=>'消息推送记录','table'=>'follow_record','readonly'=>true,'search'=>['mobile'],
                'fields'=>[
                    ['key'=>'template_id','label'=>'模板','type'=>'ref','ref'=>'follow_template','ref_label'=>'title'],
                    ['key'=>'mobile','label'=>'手机号','type'=>'text'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['0'=>'发送失败','1'=>'已发送'],'default'=>'0'],
                ],
                'list'=>['id'=>'ID','template_id'=>'模板','mobile'=>'手机号','content'=>'内容','status'=>'状态','created_at'=>'发送时间'],
            ],
            'store_reward'=>[
                'title'=>'商户额外奖励','table'=>'store_reward','filters'=>['status'],
                'fields'=>[
                    ['key'=>'store_id','label'=>'商户','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'reward_type','label'=>'奖励类型','type'=>'radio','options'=>['per_order'=>'每单奖励','target'=>'达标奖励'],'default'=>'per_order'],
                    ['key'=>'deliveryer_id','label'=>'骑手','type'=>'ref','ref'=>'deliveryer','help'=>'不选表示所有骑手'],
                    ['key'=>'start_date','label'=>'开始日期','type'=>'date'],
                    ['key'=>'cycle','label'=>'周期','type'=>'radio','options'=>['day'=>'每天','week'=>'每周','month'=>'每月'],'default'=>'day'],
                    ['key'=>'amount','label'=>'奖励金额','type'=>'number','min'=>0,'max'=>10000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['id'=>'ID','store_id'=>'商户','reward_type'=>'奖励类型','deliveryer_id'=>'骑手','start_date'=>'开始日期','cycle'=>'周期','amount'=>'奖励金额','status'=>'状态'],
            ],
            'store_ad'=>[
                'title'=>'商户列表广告图','table'=>'store_ad','order'=>'order by sort,id',
                'fields'=>[
                    ['key'=>'image','label'=>'图片','type'=>'url'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['1'=>'启用','0'=>'禁用'],'default'=>'1'],
                    ['key'=>'is_random','label'=>'随机','type'=>'radio','options'=>['1'=>'启用','0'=>'禁用'],'default'=>'0'],
                    ['key'=>'position','label'=>'位置(第几个商户后)','type'=>'number','min'=>0,'max'=>1000,'default'=>'0','help'=>'0 表示第一个商户之前'],
                    ['key'=>'sort','label'=>'排序号','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                ],
                'list'=>['image'=>'图片','status'=>'状态','is_random'=>'随机','position'=>'位置(第几个商户后)','sort'=>'排序号'],
            ],
            //---- 同城 ----
            'tc_category'=>[
                'title'=>'同城分类','table'=>'tc_category','tree'=>true,'order'=>'order by (case when parent_id=0 then id else parent_id end),parent_id<>0,id','search'=>['name'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'parent_id','label'=>'父级分类','type'=>'ref','ref'=>'tc_category','ref_top'=>true],
                    ['key'=>'name','label'=>'分类名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'image','label'=>'分类图片','type'=>'url'],
                    ['key'=>'description','label'=>'描述','type'=>'text','max_len'=>255],
                    ['key'=>'status','label'=>'开启状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['id'=>'分类id','image'=>'分类图片','parent_id'=>'父级分类','name'=>'分类名称','description'=>'描述','status'=>'开启状态'],
            ],
            'tc_slide'=>[
                'title'=>'同城幻灯片','table'=>'tc_slide','order'=>'order by sort desc,id desc','filters'=>['status'],
                'fields'=>[
                    ['key'=>'image','label'=>'图片','type'=>'url'],
                    ['key'=>'link','label'=>'链接','type'=>'url'],
                    ['key'=>'sort','label'=>'排序','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['1'=>'显示','0'=>'隐藏'],'default'=>'1'],
                ],
                'list'=>['image'=>'图片','link'=>'链接','sort'=>'排序','status'=>'状态'],
            ],
            'tc_post'=>[
                'title'=>'帖子列表','table'=>'tc_post','search'=>['content','nickname','mobile'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'category_id','label'=>'帖子分类','type'=>'ref','ref'=>'tc_category'],
                    ['key'=>'nickname','label'=>'发帖人','type'=>'text','max_len'=>50],
                    ['key'=>'mobile','label'=>'手机号','type'=>'text','max_len'=>20],
                    ['key'=>'content','label'=>'帖子内容','type'=>'textarea','max_len'=>2000,'required'=>true],
                    ['key'=>'images','label'=>'图片地址','type'=>'lines','default'=>[]],
                    ['key'=>'status','label'=>'帖子状态','type'=>'radio','options'=>['0'=>'待审核','1'=>'审核通过','2'=>'拒绝通过'],'default'=>'0'],
                ],
                'list'=>['id'=>'ID','content'=>'帖子内容','category_id'=>'帖子分类','nickname'=>'发帖人','created_at'=>'发帖时间','status'=>'帖子状态'],
            ],
            'tc_comment'=>[
                'title'=>'评论列表','table'=>'tc_comment','search'=>['content','nickname'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'post_id','label'=>'帖子ID','type'=>'number','min'=>0,'max'=>2000000000,'default'=>'0'],
                    ['key'=>'nickname','label'=>'评论人','type'=>'text','max_len'=>50],
                    ['key'=>'content','label'=>'评论内容','type'=>'textarea','max_len'=>500,'required'=>true],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['1'=>'显示','0'=>'隐藏'],'default'=>'1'],
                ],
                'list'=>['id'=>'ID','post_id'=>'帖子ID','nickname'=>'评论人','content'=>'评论内容','status'=>'状态','created_at'=>'时间'],
            ],
            'tc_complaint'=>[
                'title'=>'同城投诉','table'=>'tc_complaint','readonly'=>true,'search'=>['reason','mobile'],
                'fields'=>[['key'=>'reason','label'=>'投诉原因','type'=>'text'],['key'=>'mobile','label'=>'手机号','type'=>'text']],
                'list'=>['id'=>'ID','post_id'=>'帖子ID','mobile'=>'手机号','reason'=>'投诉原因','created_at'=>'时间'],
            ],
            //---- 万能表单 / 采购价分账 / 余额代理连锁 ----
            'form_submit'=>[
                'title'=>'万能表单','table'=>'form_submit','readonly'=>true,'search'=>['title','nickname','content'],
                'fields'=>[['key'=>'title','label'=>'标题','type'=>'text'],['key'=>'nickname','label'=>'昵称','type'=>'text'],['key'=>'avatar','label'=>'头像','type'=>'url'],['key'=>'content','label'=>'内容','type'=>'textarea']],
                'list'=>['title'=>'标题','uid'=>'用户ID','avatar'=>'头像','nickname'=>'昵称','content'=>'提交内容','created_at'=>'提交时间'],
            ],
            'purchase_price'=>[
                'title'=>'采购价分账','table'=>'purchase_price','search'=>['split_mch'],
                'fields'=>[
                    ['key'=>'store_id','label'=>'商户','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'goods_id','label'=>'商品','type'=>'ref','ref'=>'goods','ref_label'=>'title','required'=>true],
                    ['key'=>'base_price','label'=>'基础采购价格','type'=>'number','min'=>0,'max'=>100000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'rebate_rate','label'=>'返点比例','type'=>'number','min'=>0,'max'=>100,'step'=>'0.01','unit'=>'%','default'=>'0'],
                    ['key'=>'split_mch','label'=>'分账商户号','type'=>'text','max_len'=>64],
                ],
                'list'=>['store_id'=>'商户','goods_id'=>'商品','base_price'=>'基础采购价格','rebate_rate'=>'返点比例(%)','split_mch'=>'分账商户号'],
            ],
            'recharge_rule'=>[
                'title'=>'充值优惠','table'=>'recharge_rule','order'=>'order by amount',
                'fields'=>[
                    ['key'=>'amount','label'=>'充','type'=>'number','min'=>0.01,'max'=>1000000,'step'=>'0.01','unit'=>'元','default'=>'100'],
                    ['key'=>'gift','label'=>'送','type'=>'number','min'=>0,'max'=>1000000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'sort','label'=>'排序','type'=>'number','min'=>0,'max'=>100000,'default'=>'0'],
                ],
                'list'=>['amount'=>'充(元)','gift'=>'送(元)','sort'=>'排序'],
            ],
            'chain_balance'=>[
                'title'=>'余额列表','table'=>'chain_balance','readonly'=>true,'search'=>['mobile'],'order'=>'order by balance desc',
                'fields'=>[['key'=>'mobile','label'=>'手机号','type'=>'text']],
                'list'=>['id'=>'ID','mobile'=>'手机号','balance'=>'余额(元)','updated_at'=>'最后变动时间'],
            ],
            //---- 多段配送 ----
            'md_station'=>[
                'title'=>'配送站点','table'=>'md_station','search'=>['name','address'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'name','label'=>'站点名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'address','label'=>'地址','type'=>'text','max_len'=>255],
                    ['key'=>'location','label'=>'坐标(经度,纬度)','type'=>'text','max_len'=>50],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['1'=>'启用','0'=>'停用'],'default'=>'1'],
                ],
                'list'=>['id'=>'ID','name'=>'站点名称','address'=>'地址','location'=>'坐标','status'=>'状态'],
            ],
            'md_route'=>[
                'title'=>'配送路线','table'=>'md_route','search'=>['name'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'name','label'=>'路线名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'station_ids','label'=>'途经站点ID(按顺序)','type'=>'ids','default'=>[]],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['1'=>'启用','0'=>'停用'],'default'=>'1'],
                ],
                'list'=>['id'=>'ID','name'=>'路线名称','station_ids'=>'途经站点','status'=>'状态'],
            ],
            //---- 硬件 ----
            'printer'=>[
                'title'=>'MQTT打印机','table'=>'printer','search'=>['sn','name'],'filters'=>['store_id','brand','status'],
                'fields'=>[
                    ['key'=>'sn','label'=>'机器号','type'=>'text','max_len'=>64,'required'=>true],
                    ['key'=>'brand','label'=>'打印机品牌','type'=>'radio','options'=>['xinye'=>'芯烨云打印机','feie'=>'飞鹅云打印机','cloud'=>'云打印机'],'default'=>'xinye'],
                    ['key'=>'store_id','label'=>'所属商户','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'name','label'=>'打印机名称','type'=>'text','max_len'=>50],
                    ['key'=>'copies','label'=>'打印联数','type'=>'number','min'=>1,'max'=>9,'default'=>'1'],
                    ['key'=>'printer_key','label'=>'打印机密钥','type'=>'text','max_len'=>128],
                    ['key'=>'status','label'=>'是否启用','type'=>'radio','options'=>['1'=>'启用','0'=>'禁用'],'default'=>'1'],
                ],
                'list'=>['sn'=>'机器号','brand'=>'打印机品牌','store_id'=>'所属商户','name'=>'打印机名称','copies'=>'打印联数','status'=>'是否启用'],
            ],
            'lock_board'=>[
                'title'=>'存餐柜','table'=>'lock_board','search'=>['name','board_id','device_no'],
                'fields'=>[
                    ['key'=>'name','label'=>'名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'board_id','label'=>'板子ID','type'=>'text','max_len'=>64],
                    ['key'=>'sim_no','label'=>'流量卡号','type'=>'text','max_len'=>32],
                    ['key'=>'device_no','label'=>'设备号','type'=>'text','max_len'=>64],
                    ['key'=>'rider_reward','label'=>'骑手额外奖励','type'=>'number','min'=>0,'max'=>1000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'home_image','label'=>'功能首页图片','type'=>'url'],
                    ['key'=>'scan_bg','label'=>'扫码背景图片','type'=>'url'],
                ],
                'list'=>['id'=>'ID','name'=>'名称','board_id'=>'板子ID','sim_no'=>'流量卡号','device_no'=>'设备号','rider_reward'=>'骑手额外奖励'],
            ],
            'lock_channel'=>[
                'title'=>'存餐柜通道','table'=>'lock_channel','order'=>'order by board_id,channel_no','filters'=>['status'],
                'fields'=>[
                    ['key'=>'board_id','label'=>'柜子','type'=>'ref','ref'=>'lock_board','required'=>true],
                    ['key'=>'channel_no','label'=>'通道号','type'=>'text','max_len'=>20,'required'=>true],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['free'=>'空闲','used'=>'占用','broken'=>'故障'],'default'=>'free'],
                ],
                'list'=>['board_id'=>'柜子','channel_no'=>'通道号','status'=>'状态'],
            ],
            'third_lock_board'=>[
                'title'=>'第三方存储柜','table'=>'third_lock_board','search'=>['name','board_id','device_no'],
                'fields'=>[
                    ['key'=>'name','label'=>'名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'board_id','label'=>'板子ID','type'=>'text','max_len'=>64],
                    ['key'=>'sim_no','label'=>'流量卡号','type'=>'text','max_len'=>32],
                    ['key'=>'device_no','label'=>'设备号','type'=>'text','max_len'=>64],
                    ['key'=>'home_image','label'=>'功能首页图片','type'=>'url'],
                    ['key'=>'scan_bg','label'=>'扫码背景图片','type'=>'url'],
                ],
                'list'=>['id'=>'ID','name'=>'名称','board_id'=>'板子ID','sim_no'=>'流量卡号','device_no'=>'设备号'],
            ],
            'mealbox'=>[
                'title'=>'餐盒列表','table'=>'mealbox','search'=>['name','code'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'name','label'=>'餐盒名称','type'=>'text','max_len'=>50,'required'=>true],
                    ['key'=>'code','label'=>'二维码内容','type'=>'text','max_len'=>100],
                    ['key'=>'status','label'=>'餐盒状态','type'=>'radio','options'=>['1'=>'启用','0'=>'停用'],'default'=>'1'],
                ],
                'list'=>['id'=>'id','name'=>'餐盒名称','code'=>'二维码内容','status'=>'餐盒状态'],
            ],
            'tray'=>[
                'title'=>'餐盘列表','table'=>'tray','search'=>['tray_no'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'store_id','label'=>'餐厅','type'=>'ref','ref'=>'shop','required'=>true],
                    ['key'=>'tray_no','label'=>'托盘号','type'=>'text','max_len'=>20,'required'=>true],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['1'=>'启用','0'=>'停用'],'default'=>'1'],
                ],
                'list'=>['store_id'=>'餐厅名称','tray_no'=>'托盘号','status'=>'状态'],
            ],
            //---- 洗衣 ----
            'clothes_order'=>[
                'title'=>'洗衣订单','table'=>'clothes_order','readonly'=>true,'search'=>['order_sn','mobile'],'filters'=>['type','status'],
                'fields'=>[
                    ['key'=>'type','label'=>'订单类型','type'=>'radio','options'=>['normal'=>'普通订单','rewash'=>'反洗订单']],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>['wait'=>'待分拣','sorted'=>'已分拣','shelved'=>'已上架','assorted'=>'已配齐','delivered'=>'已配送']],
                ],
                'list'=>['order_sn'=>'订单号','mobile'=>'手机号','pieces'=>'件数','type'=>'订单类型','status'=>'状态','created_at'=>'下单时间'],
            ],
        ];
    }

    /**
     * 设置类插件：设置页 key(见 cls_setting::pages()) => 菜单标题
     * @return array
     */
    public function settings(): array
    {
        return [
            'errand_config'=>'跑腿设置','cut_time_config'=>'截单设置','deposit_config'=>'骑手保证金','team_reward'=>'骑手团长奖励',
            'multi_cart'=>'统一购物车','seckill_config'=>'秒杀总开关',
            'third_dada'=>'达达快送','third_sf'=>'顺丰同城','third_fengniao'=>'蜂鸟配送','third_uupt'=>'UU跑腿','third_maiyatian'=>'麦芽田','third_qingyun'=>'青云聚信',
            'tc_circle'=>'圈子信息设置','recharge_config'=>'充值设置','replace_purchase'=>'代客下单','md_config'=>'多段配送设置',
            'keloop'=>'快跑者','weather'=>'天气设置','international'=>'国际化',
        ];
    }

    /**
     * 应用菜单：分组 => 页面，cls_menu 直接引用；每项带 group，侧栏按组显示小标题
     * @return array
     */
    public function menu(): array
    {
        $r = fn($k) => ['key'=>"plugin/$k",'title'=>$this->resources()[$k]['title'],'url'=>"/plugin/items?r=$k"];
        $s = fn($k) => ['key'=>"plugin/$k",'title'=>$this->settings()[$k],'url'=>"/plugin/setting?p=$k"];
        $groups = [
            '跑腿与配送'=>[
                ['key'=>'plugin/errand_order','title'=>'跑腿订单','url'=>'/order/errand'],
                $r('errand_scene'),$s('errand_config'),
                $r('area'),$r('cut_time'),$s('cut_time_config'),
                $r('md_station'),$r('md_route'),$s('md_config'),
                $s('weather'),
            ],
            '骑手'=>[
                $r('auto_order'),$r('multi_fee'),$s('deposit_config'),$s('team_reward'),$r('store_reward'),
            ],
            '第三方配送'=>[
                $s('third_dada'),$s('third_sf'),$s('third_fengniao'),$s('third_uupt'),$s('third_maiyatian'),$s('third_qingyun'),$s('keloop'),
            ],
            '营销'=>[
                $r('discount'),$r('red_packet'),$r('meal_packet'),$r('meal_record'),$r('seckill'),$s('seckill_config'),
                $r('jielong'),$r('follow_template'),$r('follow_record'),
            ],
            '投票与抽奖'=>[
                $r('vote_activity'),$r('vote_group'),$r('vote_player'),$r('vote_gift'),$r('vote_order'),$r('vote_sponsor'),$r('vote_banner'),
                $r('draw_activity'),$r('draw_prize'),$r('draw_record'),
            ],
            '门店'=>[
                $r('business_time'),$r('brand_store'),$s('multi_cart'),$r('store_ad'),
                ['key'=>'plugin/qualify','title'=>'商户资质巡检','url'=>'/merchant/inspect'],
                $r('purchase_price'),$s('replace_purchase'),$r('form_submit'),
                ['key'=>'plugin/inventory','title'=>'商品库存','url'=>'/inventory'],
                ['key'=>'plugin/stock_log','title'=>'库存变动','url'=>'/inventory/log'],
            ],
            '余额平台连锁'=>[
                $s('recharge_config'),$r('recharge_rule'),$r('chain_balance'),
            ],
            '同城'=>[
                $r('tc_category'),$r('tc_slide'),$r('tc_post'),$r('tc_comment'),$r('tc_complaint'),$s('tc_circle'),
            ],
            '硬件'=>[
                $r('printer'),$r('lock_board'),$r('lock_channel'),$r('third_lock_board'),$r('mealbox'),$r('tray'),
            ],
            '其他'=>[
                $r('clothes_order'),$s('international'),
            ],
        ];
        $items = [];
        foreach ($groups as $group => $list){
            foreach ($list as $item){
                $items[] = $item + ['group'=>$group];
            }
        }
        return $items;
    }
}
