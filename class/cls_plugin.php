<?php
/**
 * 应用插件声明：列表类插件(通用增删改查) + 设置类插件(复用 cls_setting) + 应用菜单
 *
 * 列表类资源格式：
 *   'title'  页面标题        'table'  表名(不带 bt_ 前缀)
 *   'fields' 编辑字段(格式同 cls_setting，ref 字段的 options 由控制器按 'ref' 填充)
 *   'list'   列表列 key=>标题(可用 fields 里的 key，以及 id/created_at/updated_at)
 *   'search' 关键词搜索的列   'filters' 可筛选的 radio 字段
 *   'unique' 不能重复的字段   'readonly' 只读(不能增删改)   'order' 排序子句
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
                'title'=>'指定区域','table'=>'area','order'=>'order by (case when parent_id=0 then id else parent_id end),parent_id<>0,sort desc,id','search'=>['name'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'parent_id','label'=>'上级区域','type'=>'ref','ref'=>'area'],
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
                    ['key'=>'store_id','label'=>'商户','type'=>'ref','ref'=>'store','required'=>true],
                    ['key'=>'deliveryer_id','label'=>'骑手','type'=>'ref','ref'=>'deliveryer','required'=>true],
                    ['key'=>'pickup_interval','label'=>'取货时间间隔','type'=>'number','min'=>0,'max'=>1440,'unit'=>'分钟','default'=>'0'],
                    ['key'=>'finish_interval','label'=>'完成时间间隔','type'=>'number','min'=>0,'max'=>1440,'unit'=>'分钟','default'=>'0'],
                ],
                'list'=>['store_id'=>'商户','deliveryer_id'=>'骑手','pickup_interval'=>'取货间隔(分)','finish_interval'=>'完成间隔(分)'],
            ],
            'multi_fee'=>[
                'title'=>'一单多餐费','table'=>'multi_fee','order'=>'order by id desc','unique'=>['store_id'],'filters'=>['status'],
                'fields'=>[
                    ['key'=>'store_id','label'=>'门店','type'=>'ref','ref'=>'store','required'=>true,'help'=>'每个门店最多一个活动'],
                    ['key'=>'base_fee','label'=>'基础','type'=>'number','min'=>0,'max'=>1000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'extra_fee','label'=>'叠加','type'=>'number','min'=>0,'max'=>1000,'step'=>'0.01','unit'=>'元','default'=>'0'],
                    ['key'=>'status','label'=>'状态','type'=>'radio','options'=>self::STATUS,'default'=>'1'],
                ],
                'list'=>['store_id'=>'商户','base_fee'=>'基础','extra_fee'=>'叠加','status'=>'状态'],
            ],
            'discount'=>[
                'title'=>'全场打折','table'=>'discount','order'=>'order by id desc','unique'=>['store_id'],
                'fields'=>[
                    ['key'=>'store_id','label'=>'店铺','type'=>'ref','ref'=>'store','required'=>true],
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
                    ['key'=>'store_id','label'=>'门店','type'=>'ref','ref'=>'store','required'=>true],
                    ['key'=>'douyin_id','label'=>'抖音商户id','type'=>'text','max_len'=>64],
                ],
                'list'=>['id'=>'ID','logo'=>'logo','brand'=>'品牌','store_id'=>'商户名称','douyin_id'=>'抖音商户id'],
            ],
            'business_time'=>[
                'title'=>'营业时间设置','table'=>'business_time','order'=>'order by store_id,start_time',
                'fields'=>[
                    ['key'=>'store_id','label'=>'门店','type'=>'ref','ref'=>'store','required'=>true],
                    ['key'=>'start_time','label'=>'开始时间','type'=>'time'],
                    ['key'=>'end_time','label'=>'结束时间','type'=>'time'],
                ],
                'list'=>['store_id'=>'门店','start_time'=>'开始','end_time'=>'结束'],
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
        ];
    }

    /**
     * 应用菜单(按插件分组排好顺序)，cls_menu 直接引用
     * @return array
     */
    public function menu(): array
    {
        $r = fn($k) => ['key'=>"plugin/$k",'title'=>$this->resources()[$k]['title'],'url'=>"/plugin/items?r=$k"];
        $s = fn($k) => ['key'=>"plugin/$k",'title'=>$this->settings()[$k],'url'=>"/plugin/setting?p=$k"];
        return [
            ['key'=>'plugin/errand_order','title'=>'跑腿订单','url'=>'/order/errand'],
            $r('errand_scene'),$s('errand_config'),
            $r('area'),$r('cut_time'),$s('cut_time_config'),
            $r('auto_order'),$r('multi_fee'),$s('deposit_config'),$s('team_reward'),
            $s('third_dada'),$s('third_sf'),$s('third_fengniao'),$s('third_uupt'),$s('third_maiyatian'),$s('third_qingyun'),
            $r('discount'),$r('red_packet'),$r('meal_packet'),$r('meal_record'),$r('seckill'),$s('seckill_config'),
            $r('business_time'),$r('brand_store'),$s('multi_cart'),
            ['key'=>'plugin/inventory','title'=>'商品库存','url'=>'/inventory'],
            ['key'=>'plugin/stock_log','title'=>'库存变动','url'=>'/inventory/log'],
        ];
    }
}
