<?php
/**
 * 后台菜单 + 权限定义
 * 顶部导航 => 侧栏页面；每个页面的 key 同时是权限 key(角色的 perms 里存这个)，url 是访问地址
 * 新增页面：在这里加一项，控制器里用 $this->need('<key>') 校验
 * 带 perm 的项是同一权限下的另一个入口(key 只用来高亮菜单)：侧栏按 perm 判断显示，角色授权里不单独列出
 * 2026-10-22
 */
class cls_menu
{
    public function __construct($params = '')
    {
    }

    /**
     * @return array
     */
    public function tree(): array
    {
        return [
            ['title'=>'概述','items'=>[
                ['key'=>'dashboard','title'=>'运营概述','url'=>'/'],
                //各商户订单与收入（概述页「今日订单」进去的同一页），可导出 Excel；跟运营概述同一个权限 2026-11-14
                ['key'=>'dashboard/report','perm'=>'dashboard','title'=>'报表','url'=>'/index/today'],
            ]],
            ['title'=>'订单','items'=>[
                ['key'=>'order/takeout','title'=>'外卖-所有订单','url'=>'/order'],
                ['key'=>'order/remind','title'=>'外卖-催单','url'=>'/order/remind'],
                ['key'=>'order/refund','title'=>'外卖-退款单','url'=>'/order/refund'],
                ['key'=>'order/process','title'=>'外卖-未完成','url'=>'/order/process'],
                ['key'=>'order/dispatch','title'=>'调度中心','url'=>'/order/dispatch'],
                ['key'=>'order/dinein','title'=>'店内-所有订单','url'=>'/order/dinein'],
            ]],
            ['title'=>'数据','items'=>[
                ['key'=>'stat/kpi','title'=>'经营指标','url'=>'/stat/kpi'],
                ['key'=>'stat/order','title'=>'订单统计','url'=>'/stat'],
                ['key'=>'stat/pay','title'=>'支付方式统计','url'=>'/stat/pay'],
                ['key'=>'stat/delivery','title'=>'配送统计','url'=>'/stat/delivery'],
            ]],
            ['title'=>'顾客','items'=>[
                ['key'=>'customer/stat','title'=>'顾客统计','url'=>'/stat/customer'],
            ]],
            ['title'=>'售后','items'=>[
                ['key'=>'service/comment','title'=>'用户评价','url'=>'/comment'],
                ['key'=>'service/complaint','title'=>'顾客投诉','url'=>'/complaint'],
            ]],
            ['title'=>'营销','items'=>[
                ['key'=>'marketing/coupon','title'=>'本店红包','url'=>'/coupon'],
            ]],
            ['title'=>'财务','items'=>[
                ['key'=>'finance/trade','title'=>'交易记录','url'=>'/finance'],
                ['key'=>'finance/cash','title'=>'余额提现','url'=>'/finance/cash'],
                ['key'=>'finance/log','title'=>'账户明细','url'=>'/finance/log'],
            ]],
            ['title'=>'商户','items'=>[
                ['key'=>'merchant/list','title'=>'商户列表','url'=>'/merchant'],
                ['key'=>'merchant/dish','title'=>'菜品管理','url'=>'/dish'],
                ['key'=>'merchant/account','title'=>'商户账户','url'=>'/merchant/account'],
                ['key'=>'merchant/user','title'=>'商户后台账号','url'=>'/merchant/user'],
                ['key'=>'merchant/circle','title'=>'商户商圈','url'=>'/merchant/circle'],
                ['key'=>'merchant/join','title'=>'入驻列表','url'=>'/merchant/join'],
                ['key'=>'merchant/storage','title'=>'商家回收站','url'=>'/merchant/storage'],
                ['key'=>'merchant/cash','title'=>'提现申请','url'=>'/merchant/cash'],
                ['key'=>'merchant/log','title'=>'账户明细','url'=>'/merchant/log'],
            ]],
            //与「应用 → 硬件 → MQTT打印机」是同一个页面，用同一个权限 key；商户列表每行的「打印机」只看该店的
            ['title'=>'打印机','items'=>[
                ['key'=>'plugin/printer','title'=>'打印机列表','url'=>'/plugin/items?r=printer'],
            ]],
            ['title'=>'配送员','items'=>[
                ['key'=>'deliveryer/list','title'=>'配送员列表','url'=>'/deliveryer'],
                ['key'=>'deliveryer/cash','title'=>'提现申请','url'=>'/deliveryer/cash'],
                ['key'=>'deliveryer/log','title'=>'账户明细','url'=>'/deliveryer/log'],
                ['key'=>'deliveryer/storage','title'=>'配送员回收站','url'=>'/deliveryer/storage'],
                ['key'=>'deliveryer/group','title'=>'配送组','url'=>'/deliveryer/group'],
            ]],
            //应用插件的菜单在 cls_plugin::menu() 里维护
            ['title'=>'应用','items'=>inClass('plugin')->menu()],
            ['title'=>'小程序管理','items'=>[
                ['key'=>'wxapp/start1','title'=>'启动页1','url'=>'/wxapp'],
                ['key'=>'wxapp/start2','title'=>'启动页2','url'=>'/wxapp/start2'],
                ['key'=>'wxapp/service','title'=>'客服设置','url'=>'/wxapp/service'],
            ]],
            ['title'=>'设置','items'=>[
                //public：登录即可访问，不参与角色授权
                ['key'=>'setting/account','title'=>'账号设置','url'=>'/setting','public'=>true],
                ['key'=>'setting/store_batch','title'=>'商户批量设置','url'=>'/setting/store_batch'],
                ['key'=>'setting/deliveryer_batch','title'=>'配送员批量设置','url'=>'/setting/deliveryer_batch'],
                ['key'=>'setting/basic','title'=>'基础设置','url'=>'/setting/basic'],
                ['key'=>'setting/order','title'=>'订单相关设置','url'=>'/setting/order'],
                ['key'=>'setting/store_default','title'=>'商户默认配置','url'=>'/setting/store_default'],
                ['key'=>'setting/store_app','title'=>'商户APP设置','url'=>'/setting/store_app'],
                ['key'=>'setting/webhook','title'=>'消息推送','url'=>'/setting/webhook'],
                ['key'=>'setting/alipay','title'=>'支付宝转账','url'=>'/setting/alipay'],
            ]],
            ['title'=>'权限管理','items'=>[
                ['key'=>'auth/operator','title'=>'操作员列表','url'=>'/operator'],
                ['key'=>'auth/role','title'=>'角色列表','url'=>'/role'],
            ]],
        ];
    }

    /**
     * 所有需要授权的权限 key(不含 public 项)，保存角色时用来过滤提交的值
     * @return array
     */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->tree() as $nav){
            foreach ($nav['items'] as $item){
                if(!empty($item['public']) || isset($item['perm']))continue;
                $keys[] = $item['key'];
            }
        }
        return $keys;
    }
}
