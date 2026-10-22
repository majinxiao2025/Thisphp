<?php
/**
 * 亲点外卖公用逻辑：参数校验、商家数据格式化
 * 接口输出字段与小程序 services/api.js 约定的格式保持一致（驼峰命名，金额单位为分）
 * 2026-10-22
 */
class cls_qindian
{
    //商家查询字段：tags 转成 JSON 才能被 fetch_object 正确解析成数组
    public const SHOP_FIELDS = "id,school_id,name,logo,rating,monthly_sales,avg_price,canteen,floor,to_json(tags) as tags,"
        ."to_char(open_time,'HH24:MI') as open_time,to_char(close_time,'HH24:MI') as close_time,delivery_fee,min_order,is_open";

    /**
     * 正整数 id，非法时返回 null；结果可以直接拼进 SQL
     * @param mixed $val
     * @return int|null
     */
    public static function toId(mixed $val): ?int
    {
        if(is_int($val)){
            return $val > 0 ? $val : null;
        }
        if(is_string($val) && preg_match('/^[1-9]\d{0,9}$/',$val)){
            return (int)$val;
        }
        return null;
    }

    /**
     * 去掉首尾空白的文本，超过最大长度或不是字符串时返回 null
     * @param mixed $val
     * @param int $maxLength 最大字符数
     * @return string|null
     */
    public static function text(mixed $val, int $maxLength): ?string
    {
        if(!is_string($val)){
            return null;
        }
        $val = trim($val);
        return mb_strlen($val) <= $maxLength ? $val : null;
    }

    /**
     * 商家当前是否接单：商户后台营业开关打开，并且在营业时间内
     * close_time 小于 open_time 表示营业到次日，两者相等表示全天营业
     * @param object $shop SHOP_FIELDS 查询结果
     * @return bool
     */
    public function isOpenNow(object $shop): bool
    {
        if($shop->is_open !== 't'){
            return false;
        }
        $now = date('H:i');
        $open = $shop->open_time;
        $close = $shop->close_time;
        if($open === $close){
            return true;
        }
        return $open < $close ? ($now >= $open && $now < $close) : ($now >= $open || $now < $close);
    }

    /**
     * 商家输出格式，对应小程序 services/api.js 的 getShops
     * @param object $shop SHOP_FIELDS 查询结果
     * @return array
     */
    public function formatShop(object $shop): array
    {
        return [
            'id'=>(int)$shop->id,
            'schoolId'=>(int)$shop->school_id,
            'name'=>$shop->name,
            'logo'=>$shop->logo ?? '',
            'rating'=>(float)$shop->rating,
            'monthlySales'=>(int)$shop->monthly_sales,
            'avgPrice'=>(int)$shop->avg_price,
            'canteen'=>$shop->canteen ?? '',
            'floor'=>$shop->floor ?? '',
            'tags'=>is_array($shop->tags) ? $shop->tags : [],
            'businessHours'=>$shop->open_time.'-'.$shop->close_time,
            'deliveryFee'=>(int)$shop->delivery_fee,
            'minOrder'=>(int)$shop->min_order,
            'isOpen'=>$this->isOpenNow($shop),
        ];
    }
}
