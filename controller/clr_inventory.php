<?php
/**
 * 应用 - 商品库存管理：库存查询 / 商品 / 入库·出库·盘点 / 库存变动记录
 * 库存只能通过 change() 修改：事务 + 行锁，同时写 qd_stock_log
 * 2026-10-22
 */
class clr_inventory extends controller
{
    private array $types = ['in'=>'入库','out'=>'出库','adjust'=>'盘点调整'];

    public function __construct()
    {
        parent::__construct();
        $this->data->types = $this->types;
    }

    /**
     * 库存查询
     */
    public function index()
    {
        $this->need('plugin/inventory');
        $this->data->active = 'plugin/inventory';
        $f = $this->filters(['kw','store_id','zero']);
        //多代理（2026-11-17）：只看本代理门店的商品
        $where = 'where g.store_id in '.$this->shopIds();
        if(!empty($f['store_id']) && ctype_digit($f['store_id'])){
            $where .= ' and g.store_id='.(int)$f['store_id'];
        }
        if(($f['zero'] ?? '') === '1'){
            $where .= ' and g.stock=0';
        }
        if(isset($f['kw'])){
            $like = $this->db->like($f['kw']);
            $where .= " and (g.title ilike $like or g.category ilike $like or g.spec ilike $like)";
        }
        $this->data->total = $this->db->rows("select count(*) as goods,coalesce(sum(g.stock),0) as stock,
            coalesce(sum(g.stock*g.cost_price),0) as cost,coalesce(sum(g.stock*g.price),0) as amount from qd_goods g $where")[0] ?? null;
        $this->data->list = $this->db->select_page('qd_goods g left join qd_shop s on s.id=g.store_id',$where,
            'g.*,s.name as store_name','order by g.stock_at desc nulls last,g.id desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('库存查询');
    }

    public function edit()
    {
        $this->need('plugin/inventory');
        $this->data->active = 'plugin/inventory';
        $id = (int)get('id');
        $row = $id ? $this->db->select_one('goods','where id='.$id.' and store_id in '.$this->shopIds()) : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->stores = $this->db->select('shop','where school_id in '.$this->schoolIds().' order by id desc','id,name');
        $this->page_view($row ? '编辑商品' : '添加商品');
    }

    public function save()
    {
        $this->need('plugin/inventory');
        $this->mustPost();
        $id = $this->int('id');
        if($id && !$this->db->select_one('goods','where id='.$id.' and store_id in '.$this->shopIds(),'id')){
            $this->fail('商品不存在');
        }
        $data = [
            'store_id'=>$this->int('store_id'),
            'title'=>$this->str('title',100),
            'spec'=>$this->str('spec',50),
            'category'=>$this->str('category',50),
            'price'=>$this->money('price'),
            'cost_price'=>$this->money('cost_price'),
            'updated_at'=>date('c'),
        ];
        if($data['title'] === ''){
            $this->fail('请填写商品名称');
        }
        if(!$this->ownShop($data['store_id'])){
            $this->fail('请选择门店');
        }
        //库存不在这里改，走入库/出库
        $id ? $this->db->update('goods',['id'=>$id],$data) : $this->db->insert('goods',$data);
        $this->echo_json(['url'=>'/inventory'],'已保存');
    }

    /**
     * 删除商品：有库存或有变动记录的不能删
     */
    public function del()
    {
        $this->need('plugin/inventory');
        $this->mustPost();
        $id = $this->int('id');
        $this->mustOwn((bool)$this->db->select_one('goods','where id='.$id.' and store_id in '.$this->shopIds(),'id'),'商品不存在');
        $stock = $this->db->select_one('goods',['id'=>$id],'stock');
        if($stock === null){
            $this->fail('商品不存在');
        }
        if((int)$stock !== 0 || $this->db->select_one('stock_log',['goods_id'=>$id],'id')){
            $this->fail('商品有库存或库存记录，不能删除');
        }
        $this->db->delete('goods',['id'=>$id]);
        $this->echo_json([],'已删除');
    }

    /**
     * 入库 / 出库 / 盘点调整
     * in、out 的 num 为正数；adjust 的 num 是盘点后的实际库存
     */
    public function change()
    {
        $this->need('plugin/inventory');
        $this->mustPost();
        $id = $this->int('goods_id');
        $this->mustOwn((bool)$this->db->select_one('goods','where id='.$id.' and store_id in '.$this->shopIds(),'id'),'商品不存在');
        $type = $this->str('type',10);
        $num = $this->int('num');
        $remark = $this->str('remark');
        if(!isset($this->types[$type])){
            $this->fail('类型错误');
        }
        if($num < 0 || ($type !== 'adjust' && $num === 0) || $num > 1000000){
            $this->fail('数量不正确');
        }
        $db = $this->db;
        $db->query('BEGIN');
        $q = $db->query("select id,stock from qd_goods where id=$id for update");
        $g = $q ? pg_fetch_object($q) : null;
        if(!$g){
            $db->query('ROLLBACK');
            $this->fail('商品不存在');
        }
        $delta = match($type){'in'=>$num,'out'=>-$num,'adjust'=>$num-(int)$g->stock};
        $after = (int)$g->stock + $delta;
        if($after < 0){
            $db->query('ROLLBACK');
            $this->fail('库存不足，当前库存 '.$g->stock);
        }
        if($delta === 0){
            $db->query('ROLLBACK');
            $this->fail('库存没有变化');
        }
        $ok = $db->query("update qd_goods set stock=$after,stock_at=now(),updated_at=now() where id=$id")
            && $db->query("insert into qd_stock_log (goods_id,type,num,stock_after,remark,operator) values ($id,".$db->quote($type).",$delta,$after,"
                .$db->quote($remark).','.$db->quote($this->admin()->username).')');
        $db->query($ok ? 'COMMIT' : 'ROLLBACK');
        $ok ? $this->echo_json([],$this->types[$type].'成功，当前库存 '.$after) : $this->fail('保存失败');
    }

    /**
     * 库存变动记录(入库记录/出库记录/全部)
     */
    public function log()
    {
        $this->need('plugin/stock_log');
        $this->data->active = 'plugin/stock_log';
        $f = $this->filters(['type','goods_id','start','end']);
        $where = 'where g.store_id in '.$this->shopIds();
        if(isset($f['type']) && isset($this->types[$f['type']])){
            $where .= ' and l.type='.$this->db->quote($f['type']);
        }
        if(!empty($f['goods_id']) && ctype_digit($f['goods_id'])){
            $where .= ' and l.goods_id='.(int)$f['goods_id'];
        }
        if(isset($f['start']) && $this->isDate($f['start'])){
            $where .= ' and l.created_at >= '.$this->db->quote($f['start']);
        }
        if(isset($f['end']) && $this->isDate($f['end'])){
            $where .= ' and l.created_at < '.$this->db->quote($f['end']).'::date + 1';
        }
        $this->data->list = $this->db->select_page('qd_stock_log l left join qd_goods g on g.id=l.goods_id left join qd_shop s on s.id=g.store_id',$where,
            'l.*,g.title,g.spec,s.name as store_name','order by l.id desc');
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('库存变动');
    }
}
