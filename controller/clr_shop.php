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
        $dishes = $this->db->select('dish',"where shop_id=$shopId and status=1 order by sort,id",
            "id,category_id,name,description,coalesce(nullif(thumb,''),image) as image,price,monthly_sales,free_delivery");

        $dishGroup = [];
        foreach ($dishes as $dish){
            $dishGroup[$dish->category_id][] = [
                'id'=>(int)$dish->id,
                'name'=>$dish->name,
                'desc'=>$dish->description ?? '',
                'image'=>$dish->image ?? '',
                'price'=>(int)$dish->price,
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
