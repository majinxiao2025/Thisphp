<?php
/**
 * 扫桌码点餐（堂食，2026-11-20）
 * 商户后台「桌台与桌码」给每张桌生成小程序码，scene 是「t=桌台id」，打开小程序 pages/dinein/index，页面先调这里查桌台
 * 2026-11-20
 */
class clr_table extends controller
{
    /**
     * 桌台信息
     * GET /table/info?id=12
     * 返回 {"tableId": 12, "tableName": "A3", "shopId": 5, "shopName": "示例面馆", "isOpen": true}
     * 桌码失效、商家没开通扫码点餐、桌台停用时返回 400 和原因（直接给顾客看）
     */
    public function info(): void
    {
        $qindian = inClass('qindian'); //加载 cls_qindian
        $table = cls_qindian::dineinTable($this->db,get('id'));
        if(!$table['ok']){
            $this->echo_error($table['msg']);
        }
        $shop = $qindian->shop($this->db,$table['shopId']);
        if(!$shop){
            $this->echo_error('这家店暂时不能点餐，请找店员点餐');
        }
        $this->echo_json([
            'tableId'=>$table['id'],
            'tableName'=>$table['name'],
            'shopId'=>$table['shopId'],
            'shopName'=>$shop['name'],
            'isOpen'=>$shop['isOpen'],
        ]);
    }
}
