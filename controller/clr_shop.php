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
        $shops = $this->db->select('shop',"where school_id=$schoolId and status=1 order by sort,id",cls_qindian::SHOP_FIELDS);
        $this->echo_json(array_map(fn($shop)=>$this->qindian->formatShop($shop),$shops));
    }

    /**
     * 单个商家
     * GET /shop/detail?id=1
     */
    public function detail(): void
    {
        $this->echo_json($this->qindian->formatShop($this->findShop()));
    }

    /**
     * 商家菜单：分类及分类下的菜品，没有菜品的分类不返回
     * GET /shop/menu?id=1
     */
    public function menu(): void
    {
        $shopId = (int)$this->findShop()->id;
        $categories = $this->db->select('category',"where shop_id=$shopId and status=1 order by sort,id",'id,name');
        $dishes = $this->db->select('dish',"where shop_id=$shopId and status=1 order by sort,id",'id,category_id,name,description,image,price,monthly_sales');

        $dishGroup = [];
        foreach ($dishes as $dish){
            $dishGroup[$dish->category_id][] = [
                'id'=>(int)$dish->id,
                'name'=>$dish->name,
                'desc'=>$dish->description ?? '',
                'image'=>$dish->image ?? '',
                'price'=>(int)$dish->price,
                'sales'=>(int)$dish->monthly_sales,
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
     * 按 ?id= 查找平台状态正常的商家，找不到直接输出错误
     * @return object
     */
    private function findShop(): object
    {
        $id = cls_qindian::toId(get('id'));
        $shop = $id ? $this->db->select_one('shop',"where id=$id and status=1",cls_qindian::SHOP_FIELDS) : null;
        if(!$shop){
            $this->echo_error('商家不存在',404);
        }
        return $shop;
    }
}
