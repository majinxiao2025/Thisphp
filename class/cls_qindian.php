<?php
/**
 * 亲点外卖公用逻辑：参数校验、商家查询和格式化
 * 接口输出字段与小程序 services/api.js 约定的格式保持一致（驼峰命名，金额单位为分）
 * 商家数据以 qd_shop 为准，总后台的扩展信息在 qd_store（id 与 qd_shop.id 相同，可能还没有记录）
 * 2026-10-22
 */
class cls_qindian
{
    //商家查询字段（表别名 s=qd_shop、x=qd_store）：tags 转成 JSON 才能被 fetch_object 正确解析成数组
    //logo 优先用总后台生成的缩略图(logo_thumb)，没有时用原图
    public const SHOP_FIELDS = "s.id,s.school_id,s.direct,s.name,coalesce(nullif(s.logo_thumb,''),s.logo) as logo,s.rating,s.monthly_sales,s.avg_price,s.canteen,s.floor,to_json(s.tags) as tags,"
        ."to_char(s.open_time,'HH24:MI') as open_time,to_char(s.close_time,'HH24:MI') as close_time,s.delivery_fee,s.min_order,s.is_open,"
        ."s.description,s.notice,s.notice_on,s.delivery_minutes,coalesce(x.show_sales,1) as show_sales,"
        ."s.full_reduce,s.pickup_allowed,s.pickup_on,s.pickup_periods,s.pickup_period_on,s.box_fee,s.box_free_count,s.book_tomorrow,s.delivery_on,"
        //一单多餐费（代理后台营销插件，表别名 m=qd_multi_fee，只连启用的）：基础配送费、叠加费、起始叠加费，单位元
        ."m.base_fee as multi_base,m.extra_fee as multi_extra,m.start_price as multi_start";

    //顾客端可见的商家：上架（总后台审核不通过、隐藏、注销、删除时会同步下架），并且没有被总后台审核拦下或删除
    //总后台的「显示」开关(x.is_show)暂不使用：导入的数据大多是关闭状态，等后台核对后再启用 2026-10-23
    public const SHOP_VISIBLE = 's.status=1 and (x.id is null or (x.status=1 and x.deleted_at is null))';
    //按学校列商户（首页、搜索、推荐、领券、你常吃的）时排除平台直签商户：直签的只做扫桌码堂食，不出现在任何学校下（platform/sql/batch5_direct_shop.sql，2026-11-21）
    public const NOT_DIRECT = 's.direct=0';

    //菜品实际售价（表别名 d=qd_dish）：商户设了促销价并且低于原价时按促销价卖，下单、菜单、首页都用它
    public const DISH_PRICE = 'case when d.promo_price < d.price then d.promo_price else d.price end';
    //促销中的菜品的原价（划线价），没有促销时为 0
    public const DISH_ORIGINAL_PRICE = 'case when d.promo_price < d.price then d.price else 0 end';
    //促销中的菜品
    public const DISH_PROMO = 'd.promo_price < d.price';
    //顾客端看得到的菜品（表别名 d=qd_dish）：上架，并且没有设成「在点餐页隐藏」（batch28）
    public const DISH_VISIBLE = 'd.status=1 and d.hidden=0';
    //今天（北京时间）被标记为售罄的菜品；sold_out_date 为空时也要算「没售罄」，所以用 is not distinct from
    public const DISH_SOLD_OUT = "d.sold_out_date is not distinct from (now() at time zone 'Asia/Shanghai')::date";
    //今天（北京时间）0 点，算每日限量用
    public const TODAY_START = "(date_trunc('day',now() at time zone 'Asia/Shanghai') at time zone 'Asia/Shanghai')";

    //排序：总后台置顶的在前，然后按排序号、热度
    public const SHOP_ORDER = 'order by coalesce(x.is_top,0) desc,s.sort,coalesce(x.hot,0) desc,s.id';

    /**
     * 商家查询的 from 部分，配合 cls_postgresql::select() 使用（它会在前面加表前缀）
     * @param cls_postgresql $db
     * @return string
     */
    public static function shopFrom(cls_postgresql $db): string
    {
        return 'shop s left join '.$db->tablePre.'store x on x.id=s.id left join '.$db->tablePre.'multi_fee m on m.store_id=s.id and m.status=1';
    }

    /**
     * 查询可见的商家并格式化
     * @param cls_postgresql $db
     * @param string $where 额外条件（and 开头，只能拼校验过的整数）
     * @return array formatShop() 的结果列表
     */
    public function shops(cls_postgresql $db, string $where = ''): array
    {
        $rows = $db->select(self::shopFrom($db),'where '.self::SHOP_VISIBLE." $where ".self::SHOP_ORDER,self::SHOP_FIELDS);
        $this->deliveryFrom = self::deliveryWindow($db)['start'];
        $ids = array_map(fn($row)=>(int)$row->id,$rows);
        $periods = $this->periodsByShop($db,$ids);
        $offline = $this->printerOfflineShops($db,$ids);
        $comments = $this->commentStats($db,$ids);
        $noRider = $this->noRiderShops($db,$ids);
        $list = array_map(fn($row)=>$this->formatShop($row,$periods[(int)$row->id] ?? null,in_array((int)$row->id,$offline,true),
            $comments[(int)$row->id] ?? null,in_array((int)$row->id,$noRider,true)),$rows);
        //今天已打烊（不能下单）的排到最后，其余保持原来的顺序（usort 是稳定排序）
        usort($list,fn($a,$b)=>$a['closedToday'] <=> $b['closedToday']);
        return $list;
    }

    /**
     * 单个可见的商家，找不到返回 null
     * @param cls_postgresql $db
     * @param int $id
     * @return array|null
     */
    /**
     * 扫桌码点餐（堂食，2026-11-20）：桌码 scene「t=桌台id」对应的桌台（商户后台 clr_table，qd_shop_table）
     * 能用 = 桌台存在且启用、商户没删除、商户开了「堂食店」（qd_store.is_dinein，代理后台）、商户所在学校的代理开通了扫码点餐（qd_agent.dinein_on，平台总后台）；
     * 平台直签商户（qd_shop.direct=1）不看代理开关
     * @param cls_postgresql $db
     * @param mixed $id 桌台 id
     * @return array ['ok'=>bool,'msg'=>不能用时给顾客看的原因,'id','name'=>桌号,'shopId']
     */
    public static function dineinTable(cls_postgresql $db, mixed $id): array
    {
        $id = self::toId($id);
        $pre = $db->tablePre;
        $t = $id ? ($db->fetch_object($db->query("select t.id,t.name,t.status,t.shop_id,x.is_dinein,x.deleted_at is null as alive,a.dinein_on,s.direct "
            ."from {$pre}shop_table t join {$pre}shop s on s.id=t.shop_id left join {$pre}store x on x.id=s.id "
            ."left join {$pre}school sc on sc.id=s.school_id left join {$pre}agent a on a.id=sc.agent_id where t.id=$id"))[0] ?? null) : null;
        if(!$t || ($t->alive ?? 'f') !== 't'){
            return ['ok'=>false,'msg'=>'这个桌码已失效，请找店员点餐'];
        }
        $row = ['id'=>(int)$t->id,'name'=>(string)$t->name,'shopId'=>(int)$t->shop_id];
        //平台直签商户不属于代理，只看商户的「堂食店」开关（总后台设置）
        if(((int)($t->direct ?? 0) !== 1 && (int)($t->dinein_on ?? 0) !== 1) || (int)($t->is_dinein ?? 0) !== 1){
            return ['ok'=>false,'msg'=>'这家店暂未开通扫码点餐，请找店员点餐'] + $row;
        }
        if((int)$t->status !== 1){
            return ['ok'=>false,'msg'=>"{$t->name} 暂停扫码点餐，请找店员点餐"] + $row;
        }
        return ['ok'=>true,'msg'=>''] + $row;
    }

    public function shop(cls_postgresql $db, int $id): ?array
    {
        return $this->shops($db,"and s.id=$id")[0] ?? null;
    }

    //外卖每天开始配送的时间（shops() 里读一次，formatShop() 用）
    private string $deliveryFrom = '';

    /**
     * 外卖每天的配送时段：代理后台「系统设置 → 订单相关设置」的 delivery_start / delivery_end（qd_setting key=order），
     * 没保存过是 07:30 / 19:40，留空为不限制（2026-11-19）
     * 开始前外卖只能预约那以后送达；商户自己设的自取时段（qd_shop.pickup_periods）在这个时段以外，商户后台保存时校验
     * @param cls_postgresql $db
     * @return array ['start'=>HH:MM 或 '', 'end'=>HH:MM 或 '']
     */
    public static function deliveryWindow(cls_postgresql $db): array
    {
        static $cached = null;
        if($cached === null){
            $q = $db->query("select value from {$db->tablePre}setting where key='order'");
            $row = $q ? pg_fetch_object($q) : false;
            $saved = $row ? json_decode((string)$row->value,true) : null;
            $cached = [];
            foreach (['start'=>'07:30','end'=>'19:40'] as $k=>$default){
                $v = is_array($saved) && array_key_exists("delivery_$k",$saved) ? (string)$saved["delivery_$k"] : $default;
                $cached[$k] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$v) ? $v : '';
            }
        }
        return $cached;
    }

    /**
     * 商户设的自取时段 qd_shop.pickup_periods（jsonb，[{"start":"06:00","end":"07:30"}, ...]）→ 时段数组，格式不对的去掉
     * @param mixed $raw
     * @return array [['start'=>'06:00','end'=>'07:30'], ...]
     */
    public static function pickupPeriods(mixed $raw): array
    {
        $list = is_string($raw) ? json_decode($raw,true) : (is_array($raw) ? $raw : null);
        $out = [];
        foreach (is_array($list) ? $list : [] as $p){
            $p = (array)$p;
            $start = self::clock($p['start'] ?? null);
            $end = self::clock($p['end'] ?? null);
            if($start !== null && $end !== null && $start < $end){
                $out[] = ['start'=>$start,'end'=>$end];
            }
        }
        return $out;
    }

    /**
     * 首页的菜品卡片（推荐菜品、你常吃的、促销菜品）：菜品上架、所在分类启用，并且商家在 $shops 里（顾客端可见）
     * 按 $shops 的商家顺序排列，同一家店按菜品排序；菜品没有图片时 image 为空
     * @param cls_postgresql $db
     * @param array $shops shops() 的结果
     * @param string $where 额外条件（表别名 d=qd_dish，and 开头，只能拼校验过的整数）
     * @return array [['dishId'=>,'shopId'=>,'title'=>菜名,'shopName'=>,'image'=>,'price'=>实际售价(分),'originalPrice'=>促销前原价(分，没促销为 0)], ...]
     */
    public function dishCards(cls_postgresql $db, array $shops, string $where = ''): array
    {
        if(!$shops){
            return [];
        }
        $shopMap = array_column($shops,null,'id');
        $ids = implode(',',array_keys($shopMap)); //都是整数
        $rows = $db->select('dish d join '.$db->tablePre.'category c on c.id=d.category_id',
            "where d.shop_id in ($ids) and ".self::DISH_VISIBLE." and c.status=1 and not (".self::DISH_SOLD_OUT.") $where order by d.sort,d.id",
            "d.id,d.shop_id,d.name,coalesce(nullif(d.thumb,''),d.image) as image,".self::DISH_PRICE.' as price,'.self::DISH_ORIGINAL_PRICE.' as original_price');
        $rank = array_flip(array_keys($shopMap));
        usort($rows,fn($a,$b)=>$rank[(int)$a->shop_id] <=> $rank[(int)$b->shop_id]); //usort 稳定，同店保持菜品排序
        return array_map(fn($row)=>[
            'dishId'=>(int)$row->id,
            'shopId'=>(int)$row->shop_id,
            'title'=>$row->name,
            'shopName'=>$shopMap[(int)$row->shop_id]['name'],
            //只用菜品自己的图，没有时为空字符串（小程序显示菜名第一个字），不用商家 logo 代替，免得看起来像店铺
            'image'=>(string)($row->image ?? ''),
            'price'=>(int)$row->price,
            'originalPrice'=>(int)$row->original_price,
        ],$rows);
    }

    /**
     * 营业时段：总后台「营业时间设置」(qd_business_time) 里配了的按配置的时段，否则用 qd_shop 的开始/结束时间
     * @param cls_postgresql $db
     * @param int[] $shopIds
     * @return array 商家 id => [['start'=>'10:00','end'=>'13:00'], ...]，没有配置的商家不在结果里
     */
    private function periodsByShop(cls_postgresql $db, array $shopIds): array
    {
        if(!$shopIds){
            return [];
        }
        $ids = implode(',',$shopIds); //都是整数
        $rows = $db->select('business_time',"where store_id in ($ids) order by store_id,start_time",'store_id,start_time,end_time');
        $group = [];
        foreach ($rows as $row){
            $start = self::clock($row->start_time);
            $end = self::clock($row->end_time);
            if($start !== null && $end !== null){
                $group[(int)$row->store_id][] = ['start'=>$start,'end'=>$end];
            }
        }
        return $group;
    }

    /**
     * 商家的评价统计：审核通过的评价的综合平均分和条数
     * @param cls_postgresql $db
     * @param int[] $shopIds
     * @return array 商家 id => ['score'=>平均分, 'count'=>条数]，没有评价的不在结果里
     */
    private function commentStats(cls_postgresql $db, array $shopIds): array
    {
        if(!$shopIds){
            return [];
        }
        $ids = implode(',',$shopIds); //都是整数
        $res = $db->query("select store_id,round(avg(score),1) as score,count(*) as n from {$db->tablePre}comment "
            ."where store_id in ($ids) and status=1 group by store_id");
        $stats = [];
        foreach ($res ? $db->fetch_object($res) : [] as $row){
            $stats[(int)$row->store_id] = ['score'=>(float)$row->score,'count'=>(int)$row->n];
        }
        return $stats;
    }

    //首页商家下面的菜品里算主菜的售价下限（分）：加面、炸蛋、米饭这类小料不算热销、排在后面
    private const HOT_MAIN_PRICE = 500;

    /**
     * 首页商家下面横排显示的菜品（像淘宝、美团那样，可以左右滑动）：每家店最多 $limit 道，不够的有几道显示几道
     * 顺序：1. 热销：近 30 天真有人买过的主菜，买得多的在前；2. 店内推荐菜（商户在商户后台勾的，和首页最上面的推荐菜品 is_recommend 无关）；
     * 3. 其余的按销量（近 30 天没取消的订单份数 + 后台填的月销量），主菜在小料前；同样的再按菜品排序
     * 0 元的说明类菜品、售罄的、分类停用的不显示；必点分类里 5 元以下的（汤底、主食这类选项）不显示，5 元及以上的是主菜（如金汤麻辣烫的麻辣烫三选一），照常显示
     * @param cls_postgresql $db
     * @param int[] $shopIds
     * @param int $limit
     * @return array 商家 id => [['dishId'=>,'title'=>,'image'=>,'price'=>分,'originalPrice'=>分,'hot'=>店里买得最多的,'recommend'=>推荐菜],...]
     */
    public function hotDishes(cls_postgresql $db, array $shopIds, int $limit = 10): array
    {
        if(!$shopIds){
            return [];
        }
        $pre = $db->tablePre;
        $ids = implode(',',$shopIds); //都是整数
        $bought = 'coalesce(r.n,0)';
        $sales = "$bought + d.monthly_sales";
        $main = '('.self::DISH_PRICE.' >= '.self::HOT_MAIN_PRICE.')';
        //分档：0 热销 1 推荐 2 其余
        $tier = "case when $bought > 0 and $main then 0 when d.shop_recommend=1 then 1 else 2 end";
        $res = $db->query("select * from (select d.id,d.shop_id,d.name,coalesce(nullif(d.thumb,''),d.image) as image,"
            .self::DISH_PRICE.' as price,'.self::DISH_ORIGINAL_PRICE." as original_price,d.shop_recommend,$tier as tier,"
            ."row_number() over (partition by d.shop_id order by $tier,case when $tier=0 then $bought end desc,"
            ."case when $tier=2 then $main end desc,$sales desc,d.sort,d.id) as rn "
            ."from {$pre}dish d join {$pre}category c on c.id=d.category_id "
            ."left join (select i.dish_id,sum(i.count) as n from {$pre}order_item i join {$pre}order o on o.id=i.order_id "
            ."where o.shop_id in ($ids) and o.status<>9 and o.created_at >= now() - interval '30 days' group by i.dish_id) r on r.dish_id=d.id "
            ."where d.shop_id in ($ids) and ".self::DISH_VISIBLE." and c.status=1 and (c.required=0 or $main) and not (".self::DISH_SOLD_OUT.") and ".self::DISH_PRICE." > 0) t "
            ."where rn <= $limit order by shop_id,rn");
        $group = [];
        foreach ($res ? $db->fetch_object($res) : [] as $row){
            $group[(int)$row->shop_id][] = [
                'dishId'=>(int)$row->id,
                'title'=>$row->name,
                'image'=>(string)($row->image ?? ''),
                'price'=>(int)$row->price,
                'originalPrice'=>(int)$row->original_price,
                'hot'=>(int)$row->tier === 0 && (int)$row->rn === 1,
                'recommend'=>(int)$row->shop_recommend === 1,
            ];
        }
        return $group;
    }

    /**
     * 今天（北京时间）各菜品已经卖出的份数：没取消的订单（含待支付，超时会自动取消），算每日限量用
     * @param cls_postgresql $db
     * @param int $shopId
     * @return array 菜品 id => 份数
     */
    public function soldToday(cls_postgresql $db, int $shopId): array
    {
        $pre = $db->tablePre;
        $res = $db->query("select i.dish_id,sum(i.count) as n from {$pre}order_item i join {$pre}order o on o.id=i.order_id "
            ."where o.shop_id=$shopId and o.status<>9 and o.created_at >= ".self::TODAY_START." group by i.dish_id");
        $sold = [];
        foreach ($res ? $db->fetch_object($res) : [] as $row){
            $sold[(int)$row->dish_id] = (int)$row->n;
        }
        return $sold;
    }

    /**
     * text[] 字段（如 qd_comment.images）读出来的值整理成字符串数组：fetch_object 会把 {a,b} 拆成数组，空数组 {} 会变成 ['']
     * @param mixed $val
     * @return string[]
     */
    public static function textArray(mixed $val): array
    {
        return array_values(array_filter(is_array($val) ? $val : [],fn($v)=>is_string($v) && trim($v,'"') !== ''));
    }

    /**
     * 订单取消后把用掉的红包退回去（未付款取消、超时取消、商家接单前取消）
     * @param cls_postgresql $db
     * @param int $orderId
     */
    public static function returnCoupon(cls_postgresql $db, int $orderId): void
    {
        $db->query("update {$db->tablePre}user_coupon set order_id=0,used_at=null where order_id=$orderId");
    }

    /**
     * 满减档位规范化：只留满额、减额都是正整数并且减额小于满额的，按满额从小到大
     * @param mixed $raw qd_shop.full_reduce 解析出来的数组
     * @return array [['full'=>分,'reduce'=>分], ...]
     */
    public static function fullReduceTiers(mixed $raw): array
    {
        $tiers = [];
        foreach (is_array($raw) ? $raw : [] as $tier){
            $tier = (array)$tier;
            $full = (int)($tier['full'] ?? 0);
            $reduce = (int)($tier['reduce'] ?? 0);
            if($full > 0 && $reduce > 0 && $reduce < $full){
                $tiers[$full] = ['full'=>$full,'reduce'=>$reduce];
            }
        }
        ksort($tiers);
        return array_values($tiers);
    }

    /**
     * 套餐内容（qd_dish.combo / qd_order_item.combo）整理成 [['name'=>..,'count'=>..], ...]
     * 存的是 JSON 文本 [{"name":"可乐","count":1}]；也认最早的逗号写法「汉堡，薯条，可乐」（每样 1 个）
     * 最多 20 样，名称 20 字以内，数量 1~99；和总后台 cls_order::comboItems() 规则一致 2026-11-16
     * @param mixed $combo
     * @return array
     */
    public static function comboItems(mixed $combo): array
    {
        if(is_string($combo)){
            $combo = trim($combo);
            $combo = str_starts_with($combo,'[') ? (json_decode($combo,true) ?? [])
                : array_map(fn($name) => ['name'=>$name,'count'=>1],preg_split('/[，,、+＋\n]+/u',$combo));
        }
        $items = [];
        foreach (is_array($combo) ? $combo : [] as $item){
            $item = (array)$item;
            $name = mb_substr(trim((string)($item['name'] ?? '')),0,20);
            if($name !== ''){
                $items[] = ['name'=>$name,'count'=>max(1,min(99,(int)($item['count'] ?? 1)))];
            }
        }
        return array_slice($items,0,20);
    }

    /**
     * 套餐内容显示用的文字：「香辣鸡腿堡x1、薯条x1、可乐x1」，不是套餐的为空串（小程序菜单、订单详情显示）
     */
    public static function comboText(mixed $combo): string
    {
        return implode('、',array_map(fn($i) => $i['name'].'x'.$i['count'],self::comboItems($combo)));
    }

    /**
     * 餐盒费一份一份收的明细（分）：$fees 是每份收费菜（0 元菜已排除）的餐盒费；
     * 商家设了几份内只收一份（$freeCount=N，batch33）的，最便宜的 N 份为一组、按组里最贵的收一次，其余每份照收；0、1 为每份都收
     * 餐盒费是 0 的不算一份。餐盒费 = 结果求和；一单多餐费的叠加配送费按结果的份数算（extraDeliveryFee()）
     * 规则与小程序 utils/util.js 的 boxChargesOf() 一致
     * @param int[] $fees
     * @param int $freeCount
     * @return int[] 每次收的餐盒费，都大于 0
     */
    public static function boxCharges(array $fees, int $freeCount): array
    {
        sort($fees);
        $n = min(count($fees),$freeCount);
        $charges = $n > 1 ? array_merge([$fees[$n - 1]],array_slice($fees,$n)) : $fees;
        return array_values(array_filter($charges,fn($fee) => $fee > 0));
    }

    /**
     * 一单多餐费的叠加费：收了几份餐盒费（boxCharges() 的份数），第 2 份起每份加叠加费；没有餐盒费的不加（2026-11-16 起不再按起始叠加费的单价数）
     * 只在收配送费时加（到店自取、免配送费的不加，由调用方判断）；规则与小程序 utils/util.js 的 extraDeliveryFee() 一致
     * @param int[] $boxCharges boxCharges() 的结果
     * @param array|null $multiFee 商家的 multiFee（formatShop()），没启用一单多餐费时为 null
     * @return int 加多少（分）
     */
    public static function extraDeliveryFee(array $boxCharges, ?array $multiFee): int
    {
        if(!$multiFee || $multiFee['extra'] <= 0){
            return 0;
        }
        return max(0,count($boxCharges) - 1) * $multiFee['extra'];
    }

    /**
     * 菜品金额能享受的满减：达到的档位里减得最多的
     * @param array $tiers fullReduceTiers() 的结果
     * @param int $itemsTotal 菜品金额（分）
     * @return int 减多少（分）
     */
    public static function reduceFor(array $tiers, int $itemsTotal): int
    {
        $reduce = 0;
        foreach ($tiers as $tier){
            if($itemsTotal >= $tier['full']){
                $reduce = max($reduce,$tier['reduce']);
            }
        }
        return $reduce;
    }

    /**
     * 菜品规格选项规范化（qd_dish.options）：去掉没有名字或没有选项的分组
     * @param mixed $raw qd_dish.options 解析出来的数组
     * @return array [['name'=>,'multi'=>bool,'required'=>bool,'items'=>[['name'=>,'price'=>加价(分)], ...]], ...]
     */
    public static function dishOptions(mixed $raw): array
    {
        $groups = [];
        foreach (is_array($raw) ? $raw : [] as $group){
            $group = (array)$group;
            $items = [];
            foreach ((array)($group['items'] ?? []) as $item){
                $item = (array)$item;
                $name = trim((string)($item['name'] ?? ''));
                if($name !== ''){
                    $items[] = ['name'=>$name,'price'=>max(0,(int)($item['price'] ?? 0))];
                }
            }
            $name = trim((string)($group['name'] ?? ''));
            if($name !== '' && $items){
                $groups[] = ['name'=>$name] + self::groupLimits($group,count($items)) + ['items'=>$items];
            }
        }
        return $groups;
    }

    /**
     * 规格分组的选择个数（batch28）：可多选的分组 min 最少选几个、max 最多选几个（0 不限，不超过选项数）；
     * 单选的 max 为 1，必选的 min 为 1；勾了必选的多选分组没设最少时按最少 1 个；设了最少的就是必选
     * 代理后台、商户后台的 clr_dish::options() 和小程序菜单页按同样的规则
     * @param array $group 原始分组
     * @param int $itemCount 选项数
     * @return array ['multi'=>bool,'required'=>bool,'min'=>int,'max'=>int]
     */
    public static function groupLimits(array $group, int $itemCount): array
    {
        $multi = !empty($group['multi']);
        if(!$multi){
            $required = !empty($group['required']);
            return ['multi'=>false,'required'=>$required,'min'=>$required ? 1 : 0,'max'=>1];
        }
        $max = max(0,min($itemCount,(int)($group['max'] ?? 0)));
        $min = max(0,min($max ?: $itemCount,(int)($group['min'] ?? 0)));
        if(!empty($group['required']) && $min === 0){
            $min = 1;
        }
        return ['multi'=>true,'required'=>$min > 0,'min'=>$min,'max'=>$max];
    }

    /**
     * 菜品可售时间段规范化（qd_dish.sale_periods）：[{start, end}]，时间为 HH:MM，起止相同的去掉；空数组为不限
     * @param mixed $raw
     * @return array
     */
    public static function salePeriods(mixed $raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $p){
            $p = (array)$p;
            $start = (string)($p['start'] ?? '');
            $end = (string)($p['end'] ?? '');
            if(preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$start) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$end) && $start !== $end){
                $out[] = ['start'=>$start,'end'=>$end];
            }
        }
        return array_slice($out,0,5);
    }

    /**
     * 现在（北京时间）在不在菜品的可售时间段内；没设时间段为一直可售；跨零点的时段（22:00-02:00）也支持
     * @param array $periods salePeriods() 的结果
     * @return bool
     */
    public static function onSale(array $periods): bool
    {
        if(!$periods){
            return true;
        }
        $now = date('H:i');
        foreach ($periods as ['start'=>$start,'end'=>$end]){
            if($start < $end ? ($now >= $start && $now < $end) : ($now >= $start || $now < $end)){
                return true;
            }
        }
        return false;
    }

    /**
     * 打印机都不在线的商家：店里启用的芯烨云打印机，最近 5 分钟内查到的状态（qd_printer_status）都不是「在线正常」
     * 没有打印机、状态还没查过或太久没刷新（定时任务停了）的不算，免得误把商家关掉
     * @param cls_postgresql $db
     * @param int[] $shopIds
     * @return int[] 商家 id
     */
    private function printerOfflineShops(cls_postgresql $db, array $shopIds): array
    {
        if(!$shopIds){
            return [];
        }
        $pre = $db->tablePre;
        $ids = implode(',',$shopIds); //都是整数
        $res = $db->query("select p.store_id from {$pre}printer p left join {$pre}printer_status t on t.printer_id=p.id "
            ."and t.checked_at > now() - interval '5 minutes' where p.store_id in ($ids) and p.status=1 and p.brand='xinye' "
            ."group by p.store_id having bool_and(t.online is not null and t.online<>1)");
        return $res ? array_map(fn($row)=>(int)$row->store_id,$db->fetch_object($res)) : [];
    }

    /**
     * 没有配送员能送的商家（2026-11-30）：配送范围内没有接单中的配送员（配送员都在配送端「我的」里关了「接单中」，即休息）
     * 配送范围和配送端一致（delivery 的 clr_order::scope()、cls_autograb）：代理的配送员管本代理学校的店，平台骑手（agent_id=0）管离住址 range_km 公里内的店
     * 能送 = 接单中、审核通过、有外卖权限、开通了登录（有密码）、没删除；不要求抢单权限（代理后台可以直接指派）
     * 平台直签商户不送外卖，不用算
     * @param cls_postgresql $db
     * @param int[] $shopIds
     * @return int[] 商家 id
     */
    private function noRiderShops(cls_postgresql $db, array $shopIds): array
    {
        if(!$shopIds){
            return [];
        }
        $pre = $db->tablePre;
        $ids = implode(',',$shopIds); //都是整数
        $res = $db->query("select s.id from {$pre}shop s left join {$pre}store x on x.id=s.id left join {$pre}school sc on sc.id=s.school_id "
            ."where s.id in ($ids) and s.direct=0 and not exists (select 1 from {$pre}deliveryer d where d.work_status=1 and d.is_audit=1 "
            ."and d.perm_takeout=1 and d.deleted_at is null and d.password<>'' and ((d.agent_id>0 and d.agent_id=sc.agent_id) "
            ."or (d.agent_id=0 and qd_distance_km(d.home_lng,d.home_lat,x.lng,x.lat) <= d.range_km)))");
        return $res ? array_map(fn($row)=>(int)$row->id,$db->fetch_object($res)) : [];
    }

    /**
     * 把 9:00、09:00:00 等写法规范成 HH:MM，不合法返回 null
     * @param mixed $val
     * @return string|null
     */
    private static function clock(mixed $val): ?string
    {
        if(is_string($val) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:\d\d)?$/',trim($val),$m)){
            return sprintf('%02d:%s',$m[1],$m[2]);
        }
        return null;
    }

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
     * 现在是否在某个营业时段内
     * 时段结束时间小于开始时间表示营业到次日，两者相等表示全天营业
     * @param array $periods [['start'=>'10:00','end'=>'22:00'], ...]
     * @return bool
     */
    private function inPeriods(array $periods): bool
    {
        $now = date('H:i');
        foreach ($periods as ['start'=>$start,'end'=>$end]){
            if($start === $end
                || ($start < $end ? ($now >= $start && $now < $end) : ($now >= $start || $now < $end))){
                return true;
            }
        }
        return false;
    }

    /**
     * 休息中的商家今天还能预约的营业时段：和小程序确认订单页一样，只看今天还没开始的时段（开始时间晚于现在），都过了返回空数组（今天已打烊，不能约明天）
     * @param array $periods [['start'=>'10:00','end'=>'22:00'], ...]
     * @return array
     */
    public static function todayPeriods(array $periods): array
    {
        $now = date('H:i');
        foreach ($periods as $p){
            if($p['start'] > $now){
                return $periods;
            }
        }
        return [];
    }

    /**
     * 预约单送达日期的显示：今天为空，明天「明天」，后天「后天」，再远或已经过去的显示「11-04」；立即送出的单（delivery_at 为空）为空
     * 显示成 '预约 '.日期.' '.delivery_time，各端（小程序、小票、商户后台、配送端、代理后台）一致
     * @param string|null $deliveryAt qd_order.delivery_at
     * @return string
     */
    public static function deliveryDay(?string $deliveryAt): string
    {
        if(!$deliveryAt){
            return '';
        }
        $tz = new DateTimeZone('Asia/Shanghai');
        $at = (new DateTimeImmutable($deliveryAt))->setTimezone($tz);
        $days = (int)(new DateTimeImmutable('today',$tz))->diff($at->setTime(0,0))->format('%r%a');
        return match($days){0=>'',1=>'明天',2=>'后天',default=>$at->format('m-d')};
    }

    /**
     * 预约送达时间是否在营业时段内（含结束时间）
     * HH:MM 没有日期，表示下单后最近的这个时间：休息中的商家可以预订营业后送达，可能是第二天
     * @param array $periods [['start'=>'10:00','end'=>'22:00'], ...]
     * @param string $time HH:MM
     * @return bool
     */
    public function inDeliveryPeriods(array $periods, string $time): bool
    {
        foreach ($periods as ['start'=>$start,'end'=>$end]){
            if($start === $end
                || ($start < $end ? ($time >= $start && $time <= $end) : ($time >= $start || $time <= $end))){
                return true;
            }
        }
        return false;
    }

    /**
     * 每天几点起小程序可以预约（之前休息中的商家都不能下单，2026-11-19）
     */
    public const BOOK_FROM = '06:00';

    /**
     * 预约的送达（取餐）时间最早是营业开始后多少分钟（2026-11-19）
     */
    public const BOOK_AFTER_OPEN = 30;

    /**
     * 预约时间是否可选：在某个营业时段的「开始 + BOOK_AFTER_OPEN 分钟」到结束之间（含结束）
     * 营业到次日的时段按跨过 0 点算；全天营业（开始等于结束）的不限
     * @param array $periods [['start'=>'10:00','end'=>'22:00'], ...]
     * @param string $time HH:MM
     * @return bool
     */
    public function inBookingPeriods(array $periods, string $time): bool
    {
        $min = fn(string $t) => (int)substr($t,0,2) * 60 + (int)substr($t,3,2);
        $t = $min($time);
        foreach ($periods as ['start'=>$start,'end'=>$end]){
            if($start === $end){
                return true;
            }
            $len = ($min($end) - $min($start) + 1440) % 1440;
            $offset = ($t - $min($start) + 1440) % 1440;
            if($offset >= self::BOOK_AFTER_OPEN && $offset <= $len){
                return true;
            }
        }
        return false;
    }

    /**
     * 外卖配送的营业时间文字：开始时间早于开始配送时间的从开始配送时间算，整段都在那之前的不显示（2026-11-19）
     * @param array $periods [['start'=>'06:00','end'=>'19:40'], ...]
     * @param string $from 开始配送时间 HH:MM，空为不限
     * @return string 如「07:30-19:40」
     */
    private static function deliveryHours(array $periods, string $from): string
    {
        $out = [];
        foreach ($periods as ['start'=>$start,'end'=>$end]){
            if($from !== '' && $start < $end && $start < $from){
                if($end <= $from){
                    continue;
                }
                $start = $from;
            }
            $out[] = "$start-$end";
        }
        return implode(' ',$out ?: array_map(fn($p)=>$p['start'].'-'.$p['end'],$periods));
    }

    /**
     * 商家输出格式，对应小程序 services/api.js 的 getShops
     * - monthlySales 为 null 表示总后台关闭了「销量显示」
     * - businessPeriods 为营业时段，businessHours 为展示用的文字
     * - isOpen 为当前是否接单：商户后台营业开关打开、在营业时段内，并且小票打印机在线（打印机都离线时显示休息中，只能预约）
     * @param object $shop SHOP_FIELDS 查询结果
     * @param array|null $periods 总后台配置的营业时段，没有配置时传 null
     * @param bool $printerOffline 打印机是否都不在线（printerOfflineShops()）
     * @param array|null $comments commentStats() 里这家店的统计，没有评价时为 null
     * @param bool $noRider 配送范围内没有接单中的配送员（noRiderShops()）
     * @return array
     */
    private function formatShop(object $shop, ?array $periods, bool $printerOffline, ?array $comments, bool $noRider = false): array
    {
        $periods ??= [['start'=>$shop->open_time,'end'=>$shop->close_time]];
        $isOpen = $shop->is_open === 't' && $this->inPeriods($periods) && !$printerOffline;
        $bookable = $isOpen || (int)($shop->book_tomorrow ?? 0) === 1 ? $periods : self::todayPeriods($periods);
        //早上 BOOK_FROM（6 点）以前休息中的商家都不能预约（2026-11-19）
        $early = !$isOpen && date('H:i') < self::BOOK_FROM;
        if($early){
            $bookable = [];
        }
        $pickup = (int)($shop->pickup_allowed ?? 0) === 1 && (int)($shop->pickup_on ?? 0) === 1;
        //营业了但还没到外卖开始配送的时间（2026-11-19）：外卖只能预约那以后送达
        $from = $this->deliveryFrom;
        $deliveryLater = $isOpen && $from !== '' && date('H:i') < $from;
        //商户自己设的自取时段（配送时段以外，如 06:00-07:30、19:40-22:00）：现在在里面、营业开关打开、打印机在线，并且现在不能外卖时，只能到店自取
        //不在自取时段时和原来一样（没开通到店自取的只能外卖）
        //代理后台没允许自取功能（pickup_allowed），或商户的自取开关（pickup_period_on）关着时，自取时段不生效
        $pickupPeriods = (int)($shop->pickup_allowed ?? 0) === 1 && (int)($shop->pickup_period_on ?? 0) === 1 ? self::pickupPeriods($shop->pickup_periods ?? null) : [];
        $now = date('H:i');
        $current = null;
        foreach ($pickupPeriods as $p){
            if($now >= $p['start'] && $now < $p['end']){
                $current = $p;
                break;
            }
        }
        $direct = (int)($shop->direct ?? 0) === 1;
        $pickupOnly = $current !== null && $shop->is_open === 't' && !$printerOffline && !($isOpen && !$deliveryLater);
        $accepting = $isOpen || $pickupOnly;
        //外卖停止配送（2026-11-30）：代理后台关了这家店的外卖配送（delivery_on=0），或者配送员都休息了；
        //店照常显示、能看菜单，不能下外卖单（立即送、预约都不行）；到店自取看商户的自取开关（$pickup：代理后台允许 + 商户后台打开，或者正在商户设的自取时段里），开着的照常自取；扫桌码堂食不受影响
        $stopped = !$direct && ((int)($shop->delivery_on ?? 1) !== 1 || $noRider);
        $stoppedText = (int)($shop->delivery_on ?? 1) !== 1 ? '外卖停止配送' : '外卖临时停止配送';
        //不能自取的店外卖停了就下不了单：和「今日已打烊」一样灰显、不能加购结算（老版本小程序也能正确显示），文字换成停止配送
        $stopClosed = $stopped && !($pickup || $pickupOnly) && ($accepting || $bookable);
        return [
            'id'=>(int)$shop->id,
            'schoolId'=>(int)$shop->school_id,
            'name'=>$shop->name,
            'logo'=>$shop->logo ?? '',
            //有评价时按评价的综合平均分，没有时用后台填的评分
            'rating'=>$comments ? $comments['score'] : (float)$shop->rating,
            'commentCount'=>$comments['count'] ?? 0,
            'monthlySales'=>(int)$shop->show_sales === 1 ? (int)$shop->monthly_sales : null,
            'avgPrice'=>(int)$shop->avg_price,
            'canteen'=>$shop->canteen ?? '',
            'floor'=>$shop->floor ?? '',
            'tags'=>is_array($shop->tags) ? $shop->tags : [],
            //只能自取的时候显示现在这个自取时段「自取 06:00-07:30」，其他时候显示外卖配送的时间（开始时间不早于开始配送时间）
            'businessHours'=>$pickupOnly ? "自取 {$current['start']}-{$current['end']}" : self::deliveryHours($periods,$from),
            //只能预约当天（2026-11-15）：休息中并且今天后面没有营业时段了（已打烊）返回空数组，小程序就算不出明天的预约时间、提交不了；见 todayPeriods()
            //商家打开了「可以预约明天」（book_tomorrow）的照常返回，今天打烊后小程序给出明天的预约时间
            'businessPeriods'=>$bookable,
            'bookTomorrow'=>(int)($shop->book_tomorrow ?? 0) === 1,
            //今天已打烊、不能下单（休息中，今天后面也没有能预约的时段）：小程序显示灰色「今日已打烊」，不能加购结算（2026-11-15）
            'closedToday'=>(!$accepting && !$bookable) || $stopClosed,
            //不能下单时给顾客看的话：6 点前「早上 6:00 开始预约」，其他「商家今日已打烊，明天再来吧」（2026-11-19）；外卖停止配送的「外卖临时停止配送，暂时不能下单」
            'closedText'=>$stopClosed ? $stoppedText.'，暂时不能下单' : (!$accepting && !$bookable ? ($early ? '早上 '.self::BOOK_FROM.' 开始预约' : '商家今日已打烊，明天再来吧') : ''),
            //短的，商家卡片标签和结算按钮用
            'closedLabel'=>$stopClosed ? $stoppedText : (!$accepting && !$bookable ? ($early ? self::BOOK_FROM.' 开始预约' : '今日已打烊') : ''),
            //外卖停止配送（2026-11-30）：不能下外卖单；deliveryStoppedText 为「外卖停止配送」（代理后台关了）或「外卖临时停止配送」（配送员都休息了）
            'deliveryStopped'=>$stopped,
            'deliveryStoppedText'=>$stopped ? $stoppedText : '',
            //外卖每天开始配送的时间 HH:MM（空为不限制），送达时间不能早于它
            'deliveryFrom'=>$this->deliveryFrom,
            //营业中但还没到 deliveryFrom：外卖不能「立即送出」
            'deliveryLater'=>$deliveryLater,
            //现在只能到店自取（在商户设的自取时段里）：不能下外卖单，取餐时间最晚到 pickupUntil（这个时段结束）
            'pickupOnly'=>$pickupOnly,
            'pickupUntil'=>$pickupOnly ? $current['end'] : '',
            'pickupOnlyText'=>$pickupOnly ? "现在只能到店自取（自取到 {$current['end']}）".($from !== '' && $now < $from ? "，外卖 $from 开始配送" : '') : '',
            //商户设的自取时段，小程序只能自取时按它算可选的取餐时间
            'pickupPeriods'=>$pickupPeriods,
            //启用了一单多餐费的按它的基础配送费，否则按商户资料的配送费
            'deliveryFee'=>isset($shop->multi_base) ? (int)round($shop->multi_base * 100) : (int)$shop->delivery_fee,
            //一单多餐费：extra 叠加费、startPrice 起始叠加费（分），没启用时为 null，见 extraDeliveryFee()
            'multiFee'=>isset($shop->multi_base) ? ['extra'=>(int)round(($shop->multi_extra ?? 0) * 100),'startPrice'=>(int)round(($shop->multi_start ?? 0) * 100)] : null,
            'minOrder'=>(int)$shop->min_order,
            //每份的默认餐盒费（分）：菜品没单独设餐盒费的按它收，见 clr_order::create()；不算进起送价和满减门槛
            'boxFee'=>(int)($shop->box_fee ?? 0),
            //前几份只收一份餐盒费：一单按份数数，前 N 份合起来只收一份，超出的每份照收；0 为不启用（batch33）
            'boxFreeCount'=>(int)($shop->box_free_count ?? 0),
            //现在能下单（外卖营业中，或者在自取时段里只能自取）
            'isOpen'=>$accepting,
            'description'=>$shop->description ?? '',
            //公告只有后台开了「在顾客端显示」才输出，否则为空字符串
            'notice'=>(int)($shop->notice_on ?? 0) === 1 ? ($shop->notice ?? '') : '',
            'deliveryMinutes'=>(int)($shop->delivery_minutes ?? 30),
            //满减档位 [{full, reduce}]，商户承担
            'fullReduce'=>self::fullReduceTiers($shop->full_reduce ?? []),
            //能否到店自取：代理后台允许并且商户打开
            'pickup'=>!$direct && ($pickup || $pickupOnly),
            //平台直签商户（2026-11-21）：只能扫桌码堂食，不送外卖、不自取
            'direct'=>$direct,
        ];
    }
}
