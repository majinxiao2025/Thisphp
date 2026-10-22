<?php
/**
 * 后台菜单 + 权限定义
 * 顶部导航 => 侧栏页面；每个页面的 key 同时是权限 key(角色的 perms 里存这个)，url 是访问地址
 * 新增页面：在这里加一项，控制器里用 $this->need('<key>') 校验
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
                ['key'=>'stat/order','title'=>'订单统计','url'=>'/stat'],
                ['key'=>'stat/pay','title'=>'支付方式统计','url'=>'/stat/pay'],
                ['key'=>'stat/delivery','title'=>'配送统计','url'=>'/stat/delivery'],
            ]],
            ['title'=>'售后','items'=>[
                ['key'=>'service/comment','title'=>'用户评价','url'=>'/comment'],
            ]],
            ['title'=>'财务','items'=>[
                ['key'=>'finance/trade','title'=>'交易记录','url'=>'/finance'],
                ['key'=>'finance/cash','title'=>'余额提现','url'=>'/finance/cash'],
                ['key'=>'finance/log','title'=>'账户明细','url'=>'/finance/log'],
            ]],
            ['title'=>'商户','items'=>[
                ['key'=>'merchant/list','title'=>'商户列表','url'=>'/merchant'],
                ['key'=>'merchant/account','title'=>'商户账户','url'=>'/merchant/account'],
                ['key'=>'merchant/circle','title'=>'商户商圈','url'=>'/merchant/circle'],
                ['key'=>'merchant/join','title'=>'入驻列表','url'=>'/merchant/join'],
                ['key'=>'merchant/storage','title'=>'商家回收站','url'=>'/merchant/storage'],
                ['key'=>'merchant/cash','title'=>'提现申请','url'=>'/merchant/cash'],
                ['key'=>'merchant/log','title'=>'账户明细','url'=>'/merchant/log'],
            ]],
            ['title'=>'配送员','items'=>[
                ['key'=>'deliveryer/list','title'=>'配送员列表','url'=>'/deliveryer'],
                ['key'=>'deliveryer/cash','title'=>'提现申请','url'=>'/deliveryer/cash'],
                ['key'=>'deliveryer/log','title'=>'账户明细','url'=>'/deliveryer/log'],
                ['key'=>'deliveryer/storage','title'=>'配送员回收站','url'=>'/deliveryer/storage'],
                ['key'=>'deliveryer/group','title'=>'配送组','url'=>'/deliveryer/group'],
            ]],
            ['title'=>'权限管理','items'=>[
                ['key'=>'auth/operator','title'=>'操作员列表','url'=>'/operator'],
                ['key'=>'auth/role','title'=>'角色列表','url'=>'/role'],
            ]],
        ];
    }

    /**
     * 所有合法的权限 key，保存角色时用来过滤提交的值
     * @return array
     */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->tree() as $nav){
            foreach ($nav['items'] as $item){
                $keys[] = $item['key'];
            }
        }
        return $keys;
    }
}
