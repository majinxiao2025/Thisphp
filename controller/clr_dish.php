<?php
/**
 * 商户 - 菜品管理：按店铺管理顾客端的 qd_category / qd_dish
 * 金额单位分(页面按元填写/显示)；status 1上架/启用 0下架/停用；字段长度按顾客端表结构校验
 * 2026-10-23
 */
class clr_dish extends controller
{
    public function __construct()
    {
        parent::__construct();
        $this->need('merchant/dish');
        $this->data->active = 'merchant/dish';
        inClass('order'); //cls_order::yuan()/cents() 元分换算
    }

    /**
     * 菜品列表：?shop_id= 选店铺，再按分类/上下架/关键词筛选
     */
    public function index()
    {
        $f = $this->filters(['shop_id','category_id','status','recommend','kw']);
        $shop = $this->shop((int)($f['shop_id'] ?? 0));
        $this->data->shops = $this->db->rows('select s.id,s.name,(select count(*) from qd_dish d where d.shop_id=s.id) as dish_num,
            (select count(*) from qd_dish d where d.shop_id=s.id and d.is_recommend=1) as recommend_num
            from qd_shop s left join qd_store x on x.id=s.id where x.deleted_at is null and s.school_id in '.$this->schoolIds().' order by s.sort,s.id');
        $this->data->shop = $shop;
        $this->data->f = $f;
        $this->data->list = [];
        $this->data->categories = [];
        if($shop){
            $sid = (int)$shop->id;
            $where = "where d.shop_id=$sid";
            if(!empty($f['category_id']) && ctype_digit($f['category_id'])){
                $where .= ' and d.category_id='.(int)$f['category_id'];
            }
            if(isset($f['status']) && in_array($f['status'],['0','1'],true)){
                $where .= ' and d.status='.(int)$f['status'];
            }
            if(isset($f['recommend']) && in_array($f['recommend'],['0','1'],true)){
                $where .= ' and d.is_recommend='.(int)$f['recommend'];
            }
            if(isset($f['kw'])){
                $where .= ' and d.name ilike '.$this->db->like($f['kw']);
            }
            $this->data->list = $this->db->select_page('qd_dish d left join qd_category c on c.id=d.category_id',$where,
                "d.*,c.name as category_name,d.sold_out_date is not distinct from (now() at time zone 'Asia/Shanghai')::date as sold_out_today",
                'order by c.sort,d.category_id,d.sort,d.id',20);
            $this->data->categories = $this->categories($sid);
        }
        $this->data->query = http_build_query($f);
        $this->page_view($shop ? '菜品管理 - '.$shop->name : '菜品管理');
    }

    public function edit()
    {
        $id = (int)get('id');
        $row = $id ? $this->db->select_one('dish','where id='.$id.' and shop_id in '.$this->shopIds()) : null;
        if($id && !$row){
            $this->not404();
        }
        $shop = $this->shop($row ? (int)$row->shop_id : (int)get('shop_id'));
        if(!$shop){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->shop = $shop;
        $this->data->categories = $this->categories((int)$shop->id);
        $this->page_view(($row ? '编辑菜品' : '添加菜品').' - '.$shop->name);
    }

    public function save()
    {
        $this->mustPost();
        $id = $this->int('id');
        $old = $id ? $this->db->select_one('dish','where id='.$id.' and shop_id in '.$this->shopIds(),'id,shop_id') : null;
        if($id && !$old){
            $this->fail('菜品不存在');
        }
        $shopId = $old ? (int)$old->shop_id : $this->int('shop_id');
        if(!$this->shop($shopId)){
            $this->fail('店铺不存在');
        }
        $data = [
            'category_id'=>$this->int('category_id'),
            'name'=>$this->str('name',50),
            'description'=>$this->str('description',100),
            //套餐内容（batch34），小票在菜名下面打印
            'combo'=>cls_order::comboJson($_POST['combo'] ?? ''),
            'image'=>$this->str('image',255),
            'price'=>cls_order::cents($this->money('price')),
            'monthly_sales'=>max(0,$this->int('monthly_sales')),
            'sort'=>$this->int('sort'),
            'status'=>$this->int('status') ? 1 : 0,
            'free_delivery'=>$this->int('free_delivery') ? 1 : 0,
            'is_recommend'=>$this->int('is_recommend') ? 1 : 0,
            //每日限量，0 不限
            'daily_limit'=>max(0,min(100000,$this->int('daily_limit'))),
            //规格/口味：编辑器提交的 JSON，规范化后保存
            'options'=>json_encode(self::options($_POST['options'] ?? ''),JSON_UNESCAPED_UNICODE),
            //打折促销价：不填表示不促销（商户后台也能设置）
            'promo_price'=>trim((string)($_POST['promo_price'] ?? '')) === '' ? null : cls_order::cents($this->money('promo_price')),
            //餐盒费（每份）：留空按店铺的，填 0 不收（商户后台也能改）
            'box_fee'=>trim((string)($_POST['box_fee'] ?? '')) === '' ? null : cls_order::cents($this->money('box_fee')),
        ];
        $data += $this->extraFields();
        if($data['name'] === ''){
            $this->fail('请填写菜品名称');
        }
        if($data['promo_price'] !== null && $data['promo_price'] >= $data['price']){
            $this->fail('促销价要低于原价，不促销请留空');
        }
        if(!$this->db->select_one('category',"where id={$data['category_id']} and shop_id=$shopId",'id')){
            $this->fail('请选择这家店的分类');
        }
        if($data['image'] !== '' && !preg_match('#^(https?://|/)[^\s"<>]*$#',$data['image'])){
            $this->fail('图片地址需以 http(s):// 或 / 开头');
        }
        //小程序菜单用的缩略图，外链图片没有缩略图(空字符串)，顾客端会用原图
        $data['thumb'] = $data['image'] !== '' ? inClass('thumb')->forUrl($data['image']) : '';
        if($id){
            $this->db->update('dish',['id'=>$id],$data);
        }else{
            $this->db->insert('dish',['shop_id'=>$shopId] + $data);
        }
        $this->echo_json(['url'=>'/dish?shop_id='.$shopId],'已保存');
    }

    /**
     * 列表上的上下架、免配送费、首页推荐开关，以及「今日售罄」（标记成今天，过了今天自动恢复）
     */
    public function toggle()
    {
        $this->mustPost();
        $field = $this->str('field');
        if($field === 'sold_out'){
            $value = $this->int('value') ? "(now() at time zone 'Asia/Shanghai')::date" : 'null';
            $n = $this->db->update('dish','where id='.$this->int('id').' and shop_id in '.$this->shopIds(),"sold_out_date=$value");
            $n ? $this->echo_json([],'已保存') : $this->fail('菜品不存在');
        }
        if(!in_array($field,['status','free_delivery','is_recommend'],true)){
            $this->fail('字段错误');
        }
        $n = $this->db->update('dish','where id='.$this->int('id').' and shop_id in '.$this->shopIds(),[$field=>$this->int('value') ? 1 : 0]);
        $n ? $this->echo_json([],'已保存') : $this->fail('菜品不存在');
    }

    /**
     * 删除菜品：已经出现在订单明细里的不删，改为下架，避免历史订单对不上
     */
    public function del()
    {
        $this->mustPost();
        $id = $this->int('id');
        if(!$this->db->select_one('dish','where id='.$id.' and shop_id in '.$this->shopIds(),'id')){
            $this->fail('菜品不存在');
        }
        if($this->db->select_one('order_item',['dish_id'=>$id],'id')){
            $this->db->update('dish',['id'=>$id],['status'=>0]);
            $this->fail('该菜品已有订单记录，不能删除，已改为下架');
        }
        $this->db->delete('dish',['id'=>$id]);
        $this->echo_json([],'已删除');
    }

    /**
     * 分类：新增/修改(名称、排序、启停)
     */
    public function category_save()
    {
        $this->mustPost();
        $id = $this->int('id');
        $shopId = $this->int('shop_id');
        if(!$this->shop($shopId)){
            $this->fail('店铺不存在');
        }
        $data = ['name'=>$this->str('name',20),'sort'=>$this->int('sort'),'status'=>$this->int('status') ? 1 : 0];
        if($data['name'] === ''){
            $this->fail('请填写分类名称');
        }
        if($id){
            $n = $this->db->update('category',"where id=$id and shop_id=$shopId",$data);
            if(!$n){
                $this->fail('分类不存在');
            }
        }else{
            $this->db->insert('category',['shop_id'=>$shopId] + $data);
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
        if(!$this->db->select_one('category','where id='.$id.' and shop_id in '.$this->shopIds(),'id')){
            $this->fail('分类不存在');
        }
        if($this->db->select_one('dish',['category_id'=>$id],'id')){
            $this->fail('分类下还有菜品，请先移走或删除菜品');
        }
        $n = $this->db->delete('category',['id'=>$id]);
        $n ? $this->echo_json([],'已删除') : $this->fail('分类不存在');
    }

    /**
     * 规格/口味规范化：去掉没名字的分组和选项，最多 10 组、每组 20 个选项，加价 0~1000 元（分）
     * 格式与顾客端 api 的 cls_qindian::dishOptions() 一致
     * @param mixed $json 编辑器提交的 JSON 字符串
     * @return array
     */
    private static function options(mixed $json): array
    {
        $raw = is_string($json) ? json_decode($json,true) : null;
        $groups = [];
        foreach (is_array($raw) ? array_slice($raw,0,10) : [] as $group){
            if(!is_array($group)){
                continue;
            }
            $items = [];
            foreach (array_slice((array)($group['items'] ?? []),0,20) as $item){
                $name = mb_substr(trim((string)($item['name'] ?? '')),0,20);
                if($name !== ''){
                    $items[] = ['name'=>$name,'price'=>max(0,min(100000,(int)($item['price'] ?? 0)))];
                }
            }
            $name = mb_substr(trim((string)($group['name'] ?? '')),0,20);
            if($name !== '' && $items){
                //可多选的分组：min 最少、max 最多选几个（0 不限，不超过选项数），设了最少的就是必选；规则同 api 的 cls_qindian::groupLimits()
                $multi = !empty($group['multi']);
                $max = $multi ? max(0,min(count($items),(int)($group['max'] ?? 0))) : 1;
                $min = $multi ? max(0,min($max ?: count($items),(int)($group['min'] ?? 0))) : 0;
                $groups[] = ['name'=>$name,'multi'=>$multi,'required'=>!empty($group['required']) || $min > 0]
                    + ($multi ? ['min'=>$min,'max'=>$max] : []) + ['items'=>$items];
            }
        }
        return $groups;
    }

    /**
     * 店铺(未进回收站)，不存在返回 null
     */
    private function shop(int $id): ?object
    {
        if($id <= 0){
            return null;
        }
        //多代理（2026-11-17）：只认本代理学校的店
        return $this->db->rows("select s.id,s.name,s.box_fee from qd_shop s left join qd_store x on x.id=s.id where s.id=$id and x.deleted_at is null and s.school_id in ".$this->schoolIds())[0] ?? null;
    }

    /**
     * 店铺的分类(含菜品数)
     */
    private function categories(int $shopId): array
    {
        return $this->db->rows("select c.id,c.name,c.sort,c.status,(select count(*) from qd_dish d where d.category_id=c.id) as dish_num
            from qd_category c where c.shop_id=$shopId order by c.sort,c.id");
    }

    /**
     * 菜品的下单限制、可售时间段和展示字段（batch28，补齐原系统的菜品功能），代理后台和商户后台的菜品编辑一致
     * 可售时间段填「06:00-10:00, 16:00-20:00」，留空为不限；更多图片是表单里的 images[]
     * @return array 要写进 qd_dish 的字段
     */
    private function extraFields(): array
    {
        $min = max(1,min(99,$this->int('min_buy') ?: 1));
        $max = max(0,min(99,$this->int('max_buy')));
        if($max > 0 && $max < $min){
            $this->fail('每单限购不能少于起购份数');
        }
        $periods = [];
        foreach (preg_split('/[,，;；\s]+/u',$this->str('sale_periods',200),-1,PREG_SPLIT_NO_EMPTY) as $part){
            if(!preg_match('/^(\d{1,2})[:：](\d{2})[-~至到](\d{1,2})[:：](\d{2})$/u',$part,$m) || (int)$m[1] > 23 || (int)$m[3] > 23 || (int)$m[2] > 59 || (int)$m[4] > 59){
                $this->fail("可售时间段格式不对：$part（应写成 06:00-10:00）");
            }
            $start = sprintf('%02d:%02d',$m[1],$m[2]);
            $end = sprintf('%02d:%02d',$m[3],$m[4]);
            if($start === $end){
                $this->fail("可售时间段的开始和结束不能一样：$part");
            }
            $periods[] = ['start'=>$start,'end'=>$end];
        }
        if(count($periods) > 5){
            $this->fail('可售时间段最多 5 段');
        }
        $images = [];
        foreach ((array)($_POST['images'] ?? []) as $url){
            $url = is_string($url) ? trim($url) : '';
            if($url === ''){
                continue;
            }
            if(mb_strlen($url) > 255 || !preg_match('#^(https?://|/)[^\s"<>,{}]*$#',$url)){
                $this->fail('更多图片的地址需以 http(s):// 或 / 开头');
            }
            $images[] = $url;
        }
        return [
            'min_buy'=>$min,
            'max_buy'=>$max,
            'not_alone'=>$this->int('not_alone') ? 1 : 0,
            //jsonb 字段要传 JSON 字符串，传数组会被转成 PG 数组
            'sale_periods'=>json_encode($periods),
            'tag'=>$this->str('tag',4),
            'unit'=>$this->str('unit',4),
            'hidden'=>$this->int('hidden') ? 1 : 0,
            'detail'=>$this->str('detail',1000),
            'images'=>array_slice($images,0,6),
        ];
    }

    /**
     * 可售时间段 → 编辑框里的文字「06:00-10:00, 16:00-20:00」
     * @param mixed $periods qd_dish.sale_periods 解析出来的数组
     * @return string
     */
    public static function periodsText(mixed $periods): string
    {
        return implode(', ',array_map(fn($p)=>((array)$p)['start'].'-'.((array)$p)['end'],is_array($periods) ? $periods : []));
    }
}
