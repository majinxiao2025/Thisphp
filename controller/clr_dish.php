<?php
/**
 * 菜品管理：本店的分类(qd_category)和菜品(qd_dish)，只能操作自己店铺的数据
 * 金额单位分(页面按元填写/显示)；status 1上架/启用 0下架/停用
 * 免配送费(free_delivery)由平台在代理后台设置，这里只显示
 * 2026-10-25
 */
class clr_dish extends controller
{
    private int $sid;

    public function __construct()
    {
        parent::__construct();
        $this->sid = $this->user()->shop->id;
        $this->data->tab = 'dish';
    }

    /**
     * 菜品列表：顶部按分类切换(?cat=)，再按上下架/关键词筛选；一家店的菜品不多，不分页
     */
    public function index()
    {
        $f = $this->filters(['cat','status','kw']);
        $where = "where d.shop_id=$this->sid";
        if(!empty($f['cat']) && ctype_digit($f['cat'])){
            $where .= ' and d.category_id='.(int)$f['cat'];
        }
        if(isset($f['status']) && in_array($f['status'],['0','1'],true)){
            $where .= ' and d.status='.(int)$f['status'];
        }
        if(isset($f['kw'])){
            $where .= ' and d.name ilike '.$this->db->like($f['kw']);
        }
        $this->data->list = $this->db->rows("select d.id,d.name,d.description,d.image,coalesce(nullif(d.thumb,''),d.image) as thumb,d.price,d.promo_price,d.status,d.free_delivery,c.name as category_name
            from qd_dish d left join qd_category c on c.id=d.category_id $where order by c.sort,d.category_id,d.sort,d.id limit 500");
        $this->data->categories = $this->categories();
        $this->data->f = $f;
        $this->page_view('菜品管理');
    }

    public function edit()
    {
        $id = (int)get('id');
        $row = $id ? $this->dish($id) : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->categories = $this->categories();
        $this->data->cat = (int)get('cat');
        $this->data->back = '/dish'.($row ? '?cat='.(int)$row->category_id : '');
        $this->page_view($row ? '编辑菜品' : '添加菜品');
    }

    public function save()
    {
        $this->mustPost();
        $id = $this->int('id');
        if($id && !$this->dish($id)){
            $this->fail('菜品不存在');
        }
        $data = [
            'category_id'=>$this->int('category_id'),
            'name'=>$this->str('name',50),
            'description'=>$this->str('description',100),
            'image'=>$this->str('image',255),
            'price'=>self::cents($this->money('price')),
            'sort'=>$this->int('sort'),
            'status'=>$this->int('status') ? 1 : 0,
            //打折促销价：不填表示不促销；顾客端按促销价卖，并显示在首页促销菜品里
            'promo_price'=>trim((string)($_POST['promo_price'] ?? '')) === '' ? null : self::cents($this->money('promo_price')),
        ];
        if($data['name'] === ''){
            $this->fail('请填写菜品名称');
        }
        if($data['promo_price'] !== null && $data['promo_price'] >= $data['price']){
            $this->fail('促销价要低于原价，不促销请留空');
        }
        if(!$this->db->select_one('category',"where id={$data['category_id']} and shop_id=$this->sid",'id')){
            $this->fail('请选择分类');
        }
        if($data['image'] !== '' && !preg_match('#^(https?://|/)[^\s"<>]*$#',$data['image'])){
            $this->fail('图片地址需以 http(s):// 或 / 开头');
        }
        //小程序菜单用的缩略图，外链图片没有缩略图(空字符串)，顾客端会用原图
        $data['thumb'] = $data['image'] !== '' ? inClass('thumb')->forUrl($data['image']) : '';
        if($id){
            $this->db->update('dish',"where id=$id and shop_id=$this->sid",$data);
        }else{
            $this->db->insert('dish',['shop_id'=>$this->sid] + $data);
        }
        $this->echo_json(['url'=>'/dish?cat='.$data['category_id']],'已保存');
    }

    /**
     * 列表上的上下架开关
     */
    public function toggle()
    {
        $this->mustPost();
        if($this->str('field') !== 'status'){
            $this->fail('字段错误');
        }
        $on = $this->int('value') ? 1 : 0;
        $n = $this->db->update('dish','where id='.$this->int('id')." and shop_id=$this->sid",['status'=>$on]);
        $n ? $this->echo_json([],$on ? '已上架' : '已下架') : $this->fail('菜品不存在');
    }

    /**
     * 删除菜品：已经出现在订单明细里的不删，改为下架，避免历史订单对不上
     */
    public function del()
    {
        $this->mustPost();
        $id = $this->int('id');
        if(!$this->dish($id)){
            $this->fail('菜品不存在');
        }
        if($this->db->select_one('order_item',['dish_id'=>$id],'id')){
            $this->db->update('dish',['id'=>$id],['status'=>0]);
            $this->fail('该菜品已有订单记录，不能删除，已改为下架');
        }
        $this->db->delete('dish',['id'=>$id]);
        $this->echo_json(['url'=>'/dish'],'已删除');
    }

    /**
     * 分类管理页
     */
    public function category()
    {
        $this->data->categories = $this->categories();
        $this->data->back = '/dish';
        $this->page_view('分类管理');
    }

    /**
     * 分类：新增/修改(名称、排序、启停)
     */
    public function category_save()
    {
        $this->mustPost();
        $id = $this->int('id');
        $data = ['name'=>$this->str('name',20),'sort'=>$this->int('sort'),'status'=>$this->int('status') ? 1 : 0];
        if($data['name'] === ''){
            $this->fail('请填写分类名称');
        }
        if($id){
            if(!$this->db->update('category',"where id=$id and shop_id=$this->sid",$data)){
                $this->fail('分类不存在');
            }
        }else{
            $this->db->insert('category',['shop_id'=>$this->sid] + $data);
        }
        $this->echo_json([],'已保存');
    }

    /**
     * 删除分类：分类下还有菜品的不能删
     */
    public function category_del()
    {
        $this->mustPost();
        $id = $this->int('id');
        if($this->db->select_one('dish',['category_id'=>$id],'id')){
            $this->fail('分类下还有菜品，请先移走或删除菜品');
        }
        $n = $this->db->delete('category',"where id=$id and shop_id=$this->sid");
        $n ? $this->echo_json([],'已删除') : $this->fail('分类不存在');
    }

    /**
     * 本店的一个菜品，不是本店的返回 null
     */
    private function dish(int $id): ?object
    {
        return $id > 0 ? $this->db->select_one('dish',"where id=$id and shop_id=$this->sid") : null;
    }

    /**
     * 本店的分类(含菜品数)
     */
    private function categories(): array
    {
        return $this->db->rows("select c.id,c.name,c.sort,c.status,(select count(*) from qd_dish d where d.category_id=c.id) as dish_num
            from qd_category c where c.shop_id=$this->sid order by c.sort,c.id");
    }
}
