<?php
/**
 * 商家接口
 * 2026-10-22
 */
class clr_shop extends controller
{
    private cls_qindian $qindian;

    public function __construct()
    {
        parent::__construct();
        $this->qindian = inClass('qindian');
    }

    /**
     * 某个学校的商家列表
     * GET /shop/list?school_id=1
     * 每家店带上 hotDishes：首页商家下面显示的打折、热销菜品，见 cls_qindian::hotDishes()
     */
    public function list(): void
    {
        $schoolId = cls_qindian::toId(get('school_id'));
        if(!$schoolId){
            $this->echo_error('参数错误');
        }
        $shops = $this->qindian->shops($this->db,"and s.school_id=$schoolId and ".cls_qindian::NOT_DIRECT);
        $hot = $this->qindian->hotDishes($this->db,array_column($shops,'id'));
        foreach ($shops as &$shop){
            $shop['hotDishes'] = $hot[$shop['id']] ?? [];
        }
        unset($shop);
        $this->echo_json($shops);
    }

    /**
     * 单个商家
     * GET /shop/detail?id=1
     */
    public function detail(): void
    {
        $this->echo_json($this->findShop());
    }

    /**
     * 商家菜单：分类及分类下的菜品，没有菜品的分类不返回
     * GET /shop/menu?id=1
     */
    public function menu(): void
    {
        $shop = $this->findShop();
        $shopId = $shop['id'];
        //记一次「进店」给监控大屏（带了登录态的记是谁，没带的记 0）
        $this->logVisit(2,$this->tokenUid() ?? 0,$shopId,(int)$shop['schoolId']);
        $categories = $this->db->select('category',"where shop_id=$shopId and status=1 order by sort,id",'id,name,required');
        //菜品图优先用总后台生成的缩略图(thumb)，没有时用原图
        $dishes = $this->db->select('dish d',"where d.shop_id=$shopId and ".cls_qindian::DISH_VISIBLE." order by d.sort,d.id",
            "d.id,d.category_id,d.name,d.description,d.combo,coalesce(nullif(d.thumb,''),d.image) as image,d.image as big_image,"
            .cls_qindian::DISH_PRICE.' as price,'.cls_qindian::DISH_ORIGINAL_PRICE.' as original_price,d.monthly_sales,d.free_delivery,'
            .'d.options,d.daily_limit,d.box_fee,d.min_buy,d.max_buy,d.not_alone,d.sale_periods,d.tag,d.unit,d.detail,d.images,'
            .'('.cls_qindian::DISH_SOLD_OUT.') as sold_out');
        $sold = $this->qindian->soldToday($this->db,$shopId);

        $dishGroup = [];
        foreach ($dishes as $dish){
            //每日限量：今天还剩几份，不限量为 null；卖完或商户标记了售罄都算售罄
            $limit = (int)$dish->daily_limit;
            $remaining = $limit > 0 ? max(0,$limit - ($sold[(int)$dish->id] ?? 0)) : null;
            $dishGroup[$dish->category_id][] = [
                'id'=>(int)$dish->id,
                'name'=>$dish->name,
                'desc'=>$dish->description ?? '',
                //套餐内容 [{name, count}] 和显示文字「香辣鸡腿堡x1、薯条x1」，不是套餐的为空（batch34/35）
                'combo'=>cls_qindian::comboItems($dish->combo ?? ''),
                'comboText'=>cls_qindian::comboText($dish->combo ?? ''),
                'image'=>$dish->image ?? '',
                'bigImage'=>$dish->big_image ?? '', //原图，点菜品图放大看时用
                'price'=>(int)$dish->price, //实际售价，促销中的为促销价
                'originalPrice'=>(int)$dish->original_price, //促销前的原价（划线价），没有促销时为 0
                'sales'=>(int)$dish->monthly_sales,
                'freeDelivery'=>(int)$dish->free_delivery === 1, //购物车全是免配送费菜品时不收配送费
                //每份的餐盒费（分），null 表示没单独设、按商家的 boxFee 收；0 元的菜不收
                'boxFee'=>$dish->box_fee === null ? null : (int)$dish->box_fee,
                //规格/口味选项 [{name, multi, required, items: [{name, price 加价}]}]，没有时为空数组
                'options'=>cls_qindian::dishOptions($dish->options ?? []),
                'soldOut'=>($dish->sold_out ?? 'f') === 't' || $remaining === 0,
                'remaining'=>$remaining,
                //下单限制（batch28）：minBuy 几份起购、maxBuy 每单限购（0 不限）、notAlone 单点不送（不能只点这类菜）
                'minBuy'=>max(1,(int)($dish->min_buy ?? 1)),
                'maxBuy'=>(int)($dish->max_buy ?? 0),
                'notAlone'=>(int)($dish->not_alone ?? 0) === 1,
                //可售时间段 [{start, end}]（空为不限），onSale 现在能不能买
                'salePeriods'=>$periods = cls_qindian::salePeriods($dish->sale_periods ?? []),
                'onSale'=>cls_qindian::onSale($periods),
                //展示：自定义标签（热卖、新品）、单位（份/碗/杯）、详情文字、更多图片（点菜品图时左右滑动看）
                'tag'=>(string)($dish->tag ?? ''),
                'unit'=>(string)($dish->unit ?? ''),
                'detail'=>(string)($dish->detail ?? ''),
                'images'=>array_values(array_filter(is_array($dish->images ?? null) ? $dish->images : [],fn($u)=>is_string($u) && $u !== '')),
            ];
        }
        $data = [];
        foreach ($categories as $category){
            if(!empty($dishGroup[$category->id])){
                $data[] = [
                    'id'=>(int)$category->id,
                    'name'=>$category->name,
                    'required'=>(int)($category->required ?? 0) === 1, //必点：至少选一份才能下单（分类下的菜都售罄时不要求，见 clr_order::create()）
                    'dishes'=>$dishGroup[$category->id],
                ];
            }
        }
        $this->echo_json($data);
    }

    /**
     * 按菜名搜本校的商家：首页搜索框除了按店名、食堂、标签在本地筛选，还用它找卖这道菜的店
     * GET /shop/search?school_id=1&kw=鸡排
     * 返回 [{"shopId": 1, "dishes": ["香酥鸡排", ...]}, ...]，每家店最多 3 个菜名，按商家排序
     */
    public function search(): void
    {
        $schoolId = cls_qindian::toId(get('school_id'));
        $kw = cls_qindian::text(get('kw'),20);
        if(!$schoolId || $kw === null){
            $this->echo_error('参数错误');
        }
        if($kw === ''){
            $this->echo_json([]);
            return;
        }
        $shops = $this->qindian->shops($this->db,"and s.school_id=$schoolId and ".cls_qindian::NOT_DIRECT);
        //关键词里的 % _ \ 按普通字符匹配
        $like = pg_escape_literal('%'.addcslashes($kw,'%_\\').'%');
        $group = [];
        foreach ($this->qindian->dishCards($this->db,$shops,"and d.name ilike $like") as $card){
            if(count($group[$card['shopId']] ?? []) < 3){
                $group[$card['shopId']][] = $card['title'];
            }
        }
        $data = [];
        foreach ($group as $shopId=>$dishes){
            $data[] = ['shopId'=>$shopId,'dishes'=>$dishes];
        }
        $this->echo_json($data);
    }

    //商家评价每页条数
    private const COMMENT_PAGE_SIZE = 10;

    /**
     * 商家的评价：审核通过的，最新的在前；第 1 页带上评分汇总
     * GET /shop/comments?id=1&page=1
     * 返回 {"summary": {score, goodsScore, deliveryScore, count}（只在第 1 页）, "list": [...], "hasMore": bool}
     * 每条 {nickname（打码）, avatar, score, content, images, reply, createdAt, items（点的菜）}
     */
    public function comments(): void
    {
        $shopId = $this->findShop()['id'];
        $page = cls_qindian::toId(get('page') ?? '1') ?? 1;
        $pre = $this->db->tablePre;
        $limit = self::COMMENT_PAGE_SIZE + 1;
        $offset = ($page - 1) * self::COMMENT_PAGE_SIZE;
        $rows = $this->db->fetch_object($this->db->query("select c.id,c.order_id,c.score,c.content,c.images,c.reply,"
            ."to_char(c.created_at,'YYYY-MM-DD') as created_at,u.nickname,u.avatar from {$pre}comment c "
            ."left join {$pre}user u on u.id=c.user_id and c.user_id>0 where c.store_id=$shopId and c.status=1 "
            ."order by c.id desc limit $limit offset $offset"));
        $hasMore = count($rows) > self::COMMENT_PAGE_SIZE;
        $rows = array_slice($rows,0,self::COMMENT_PAGE_SIZE);
        //点的菜：每条评价对应订单的菜名
        $items = [];
        $orderIds = array_filter(array_map(fn($row)=>(int)$row->order_id,$rows));
        if($orderIds){
            $res = $this->db->query("select order_id,string_agg(name,'、' order by id) as names from {$pre}order_item "
                ."where order_id in (".implode(',',$orderIds).") group by order_id");
            foreach ($res ? $this->db->fetch_object($res) : [] as $row){
                $items[(int)$row->order_id] = $row->names;
            }
        }
        $data = [
            'list'=>array_map(fn($row)=>[
                'id'=>(int)$row->id,
                'nickname'=>self::maskName((string)($row->nickname ?? '')),
                'avatar'=>(string)($row->avatar ?? ''),
                'score'=>(int)$row->score,
                'content'=>(string)($row->content ?? ''),
                'images'=>cls_qindian::textArray($row->images ?? null),
                'reply'=>(string)($row->reply ?? ''),
                'createdAt'=>$row->created_at,
                'items'=>$items[(int)$row->order_id] ?? '',
            ],$rows),
            'hasMore'=>$hasMore,
        ];
        if($page === 1){
            $sum = $this->db->fetch_object($this->db->query("select count(*) as n,round(avg(score),1) as score,round(avg(goods_score),1) as goods,"
                ."round(avg(delivery_score),1) as delivery from {$pre}comment where store_id=$shopId and status=1"))[0];
            $data['summary'] = [
                'count'=>(int)$sum->n,
                'score'=>(float)($sum->score ?? 0),
                'goodsScore'=>(float)($sum->goods ?? 0),
                'deliveryScore'=>(float)($sum->delivery ?? 0),
            ];
        }
        $this->echo_json($data);
    }

    /**
     * 评价里的昵称只显示第一个字，如「小明」→「小**」；没设置昵称的显示「亲点用户」
     * @param string $name
     * @return string
     */
    private static function maskName(string $name): string
    {
        return $name === '' ? '亲点用户' : mb_substr($name,0,1).'**';
    }

    //首页促销菜品最多显示的数量
    private const MAX_PROMOS = 20;

    /**
     * 某个学校正在打折促销的菜品（商户设了低于原价的促销价），首页显示在「全部商家」上面，按商家排序
     * GET /shop/promos?school_id=1
     * 返回 cls_qindian::dishCards() 的格式
     */
    public function promos(): void
    {
        $schoolId = cls_qindian::toId(get('school_id'));
        if(!$schoolId){
            $this->echo_error('参数错误');
        }
        $shops = $this->qindian->shops($this->db,"and s.school_id=$schoolId and ".cls_qindian::NOT_DIRECT);
        $cards = $this->qindian->dishCards($this->db,$shops,'and '.cls_qindian::DISH_PROMO);
        $this->echo_json(array_slice($cards,0,self::MAX_PROMOS));
    }

    /**
     * 按 ?id= 查找顾客端可见的商家，找不到直接输出错误
     * @return array cls_qindian::shop() 的结果
     */
    private function findShop(): array
    {
        $id = cls_qindian::toId(get('id'));
        $shop = $id ? $this->qindian->shop($this->db,$id) : null;
        if(!$shop){
            $this->echo_error('商家不存在',404);
        }
        return $shop;
    }
}
