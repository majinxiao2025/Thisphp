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
     */
    public function list(): void
    {
        $schoolId = cls_qindian::toId(get('school_id'));
        if(!$schoolId){
            $this->echo_error('参数错误');
        }
        $this->echo_json($this->qindian->shops($this->db,"and s.school_id=$schoolId"));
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
        $shopId = $this->findShop()['id'];
        $categories = $this->db->select('category',"where shop_id=$shopId and status=1 order by sort,id",'id,name');
        //菜品图优先用总后台生成的缩略图(thumb)，没有时用原图
        $dishes = $this->db->select('dish d',"where d.shop_id=$shopId and d.status=1 order by d.sort,d.id",
            "d.id,d.category_id,d.name,d.description,coalesce(nullif(d.thumb,''),d.image) as image,d.image as big_image,"
            .cls_qindian::DISH_PRICE.' as price,'.cls_qindian::DISH_ORIGINAL_PRICE.' as original_price,d.monthly_sales,d.free_delivery');

        $dishGroup = [];
        foreach ($dishes as $dish){
            $dishGroup[$dish->category_id][] = [
                'id'=>(int)$dish->id,
                'name'=>$dish->name,
                'desc'=>$dish->description ?? '',
                'image'=>$dish->image ?? '',
                'bigImage'=>$dish->big_image ?? '', //原图，点菜品图放大看时用
                'price'=>(int)$dish->price, //实际售价，促销中的为促销价
                'originalPrice'=>(int)$dish->original_price, //促销前的原价（划线价），没有促销时为 0
                'sales'=>(int)$dish->monthly_sales,
                'freeDelivery'=>(int)$dish->free_delivery === 1, //购物车全是免配送费菜品时不收配送费
            ];
        }
        $data = [];
        foreach ($categories as $category){
            if(!empty($dishGroup[$category->id])){
                $data[] = [
                    'id'=>(int)$category->id,
                    'name'=>$category->name,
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
        $shops = $this->qindian->shops($this->db,"and s.school_id=$schoolId");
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
        $shops = $this->qindian->shops($this->db,"and s.school_id=$schoolId");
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
