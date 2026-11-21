<?php
//套餐内容的整理用总后台的 cls_order::comboItems()（编辑页视图也用到），在文件开头加载
require_once $GLOBALS['config']->admin_dir.'/class/cls_order.php';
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
        $this->data->list = $this->db->rows("select d.id,d.name,d.description,d.image,coalesce(nullif(d.thumb,''),d.image) as thumb,d.price,d.promo_price,d.status,d.free_delivery,d.shop_recommend,c.name as category_name,
            d.options,d.daily_limit,d.sold_out_date is not distinct from (now() at time zone 'Asia/Shanghai')::date as sold_out_today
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
        $this->data->categories = $this->categories();
        $this->data->cat = (int)get('cat');
        //从菜品库选（?lib=菜品库 id，2026-11-21）：带入菜名、参考价、单位、规格、套餐内容；分类按名字对上本店已有的
        $this->data->lib = null;
        if(!$row && ($lib = $this->libraryRow((int)get('lib')))){
            $this->data->lib = $lib;
            $row = (object)['id'=>0,'name'=>$lib->name,'price'=>(int)$lib->price,'unit'=>$lib->unit,'description'=>$lib->description,
                'options'=>$lib->options,'combo'=>$lib->combo,'not_alone'=>(int)$lib->not_alone,'status'=>1,'image'=>(string)($lib->image ?? '')];
            if(!$this->data->cat){
                foreach ($this->data->categories as $c){
                    if($c->name === $lib->cname){
                        $this->data->cat = (int)$c->id;
                    }
                }
            }
        }
        $this->data->row = $row;
        $this->data->back = $this->data->lib ? '/dish/library' : '/dish'.($row ? '?cat='.(int)$row->category_id : '');
        $this->page_view($row && (int)$row->id ? '编辑菜品' : ($this->data->lib ? '添加菜品（菜品库）' : '添加菜品'));
    }

    /**
     * 通用菜品库（global_admin/sql/batch43、batch44，2026-11-21）：两级分类树 qd_dish_lib_category（业态 → 品类）+ 菜品 qd_dish_library（参考价区间、标签、别名）
     * 平台在总后台「菜品库」维护；这里按业态、品类、标签筛选，搜索也匹配别名；点菜品进添加菜品页带入（edit?lib=），或勾选几道一次加入本店（library_add）
     * 本店已有同名菜品的标「本店已有」
     */
    public function library()
    {
        $rows = $this->db->rows(self::LIB_SELECT." where d.status=1 and c.status=1 and p.status=1 order by p.sort,p.id,c.sort,c.id,d.sort,d.id");
        $mine = array_flip(array_map(fn($d)=>$d->name,$this->db->select('dish',"where shop_id=$this->sid",'name')));
        $bizs = [];
        foreach ($rows as $r){
            $r->has = isset($mine[$r->name]);
            //数据库层把 [...] 解码成对象数组、{...} 拆成数组
            $r->spec = implode('；',array_map(fn($g)=>is_object($g) ? (string)($g->name ?? '') : (string)($g['name'] ?? ''),is_array($r->options) ? $r->options : []));
            $r->tags = self::pgArray($r->tags ?? []);
            $r->aliases = self::pgArray($r->aliases ?? []);
            $bizs[(int)$r->pid]['name'] = $r->pname;
            $bizs[(int)$r->pid]['cats'][(int)$r->cid]['name'] = $r->cname;
            $bizs[(int)$r->pid]['cats'][(int)$r->cid]['dishes'][] = $r;
        }
        $this->data->bizs = $bizs;
        $this->data->count = count($rows);
        $this->data->back = '/dish';
        $this->page_view('菜品库');
    }

    /**
     * 勾选的菜品加入本店（ids[]）：每道菜放进本店和它品类同名的分类，没有就新建（排在最后）；这个分类里已有同名菜的跳过
     * 加入的菜默认下架，商户改好价格、传好图片再上架；菜品库里有图片的一起带入（平台上传的可商用示意图）
     */
    public function library_add()
    {
        $this->mustPost();
        $ids = array_values(array_unique(array_filter(array_map('intval',(array)($_POST['ids'] ?? [])),fn($v)=>$v > 0)));
        if(!$ids){
            $this->fail('请先勾选要加入的菜品');
        }
        if(count($ids) > 200){
            $this->fail('一次最多加入 200 道菜');
        }
        $rows = $this->db->rows(self::LIB_SELECT.' where d.status=1 and d.id in ('.implode(',',$ids).') order by p.sort,c.sort,d.sort,d.id');
        $catIds = [];
        $have = [];
        $added = 0;
        $thumb = inClass('thumb');
        foreach ($rows as $i=>$d){
            $catId = $catIds[$d->cname] ??= $this->ensureCategory($d->cname);
            $have[$catId] ??= array_flip(array_map(fn($x)=>$x->name,$this->db->select('dish',"where shop_id=$this->sid and category_id=$catId",'name')));
            if(isset($have[$catId][$d->name])){
                continue;
            }
            $image = (string)($d->image ?? '');
            $this->db->insert('dish',['shop_id'=>$this->sid,'category_id'=>$catId,'name'=>$d->name,'price'=>(int)$d->price,'unit'=>$d->unit,
                'description'=>$d->description,'options'=>json_encode(is_array($d->options) ? $d->options : [],JSON_UNESCAPED_UNICODE),
                'combo'=>cls_order::comboJson($d->combo ?? ''),'not_alone'=>(int)$d->not_alone,'sort'=>$i + 1,'status'=>0,
                'image'=>$image,'thumb'=>$image !== '' ? $thumb->forUrl($image) : '']);
            $have[$catId][$d->name] = true;
            $added++;
        }
        $skipped = count($rows) - $added;
        $first = $catIds ? reset($catIds) : 0;
        $this->echo_json(['url'=>'/dish?status=0'.($first && count($catIds) === 1 ? '&cat='.$first : '')],
            "已加入 $added 道菜（默认下架，改好价格、传好图片再上架）".($skipped ? "，$skipped 道本店已有，跳过" : ''));
    }

    //菜品库查询（d=菜品 c=品类 p=业态）
    private const LIB_SELECT = 'select d.id,d.name,d.price,d.price_min,d.price_max,d.unit,d.description,d.options,d.combo,d.not_alone,d.image,d.tags,d.aliases,
            c.id as cid,c.name as cname,p.id as pid,p.name as pname
        from qd_dish_library d join qd_dish_lib_category c on c.id=d.category_id join qd_dish_lib_category p on p.id=c.parent_id';

    /**
     * 本店叫这个名字的分类 id，没有就新建一个（排在最后）
     */
    private function ensureCategory(string $name): int
    {
        $id = (int)$this->db->select_one('category',"where shop_id=$this->sid and name=".$this->db->quote($name),'id');
        if($id){
            return $id;
        }
        $sort = (int)($this->db->rows("select coalesce(max(sort),0) as m from qd_category where shop_id=$this->sid")[0]->m ?? 0);
        $this->db->insert('category',['shop_id'=>$this->sid,'name'=>mb_substr($name,0,20),'sort'=>$sort + 1,'status'=>1,'required'=>0]);
        return (int)$this->db->getInsertId;
    }

    /**
     * PG 数组列：数据库层已拆成数组时去掉引号，空的返回 []
     */
    private static function pgArray(mixed $v): array
    {
        if(!is_array($v)){
            return [];
        }
        return array_values(array_filter(array_map(fn($x)=>trim((string)$x,'"'),$v),fn($x)=>$x !== ''));
    }

    /**
     * 菜品库里的一道菜（启用的，含品类名），没有返回 null
     */
    private function libraryRow(int $id): ?object
    {
        return $id > 0 ? ($this->db->rows(self::LIB_SELECT." where d.id=$id and d.status=1")[0] ?? null) : null;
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
            //套餐内容（batch34），小票在菜名下面打印
            'combo'=>cls_order::comboJson($_POST['combo'] ?? ''),
            'image'=>$this->str('image',255),
            'price'=>self::cents($this->money('price')),
            'sort'=>$this->int('sort'),
            'status'=>$this->int('status') ? 1 : 0,
            //店内推荐：小程序首页本店下面那一行菜里排在热销后面、标「推荐」（首页最上面的推荐菜品由平台设置，和这个无关）
            'shop_recommend'=>$this->int('shop_recommend') ? 1 : 0,
            //打折促销价：不填表示不促销；顾客端按促销价卖，并显示在首页促销菜品里
            'promo_price'=>trim((string)($_POST['promo_price'] ?? '')) === '' ? null : self::cents($this->money('promo_price')),
            //每日限量，0 不限
            'daily_limit'=>max(0,min(100000,$this->int('daily_limit'))),
            //规格/口味：编辑器提交的 JSON，规范化后保存
            'options'=>json_encode(self::options($_POST['options'] ?? ''),JSON_UNESCAPED_UNICODE),
            //餐盒费（每份）：留空按店铺资料里的，填 0 不收
            'box_fee'=>trim((string)($_POST['box_fee'] ?? '')) === '' ? null : self::cents($this->money('box_fee')),
        ];
        $data += $this->extraFields();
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
     * 列表上的上下架开关、今日售罄（标记成今天，过了今天自动恢复）
     */
    public function toggle()
    {
        $this->mustPost();
        if($this->str('field') === 'sold_out'){
            $value = $this->int('value') ? "(now() at time zone 'Asia/Shanghai')::date" : 'null';
            $n = $this->db->update('dish','where id='.$this->int('id')." and shop_id=$this->sid","sold_out_date=$value");
            $n ? $this->echo_json([],$this->int('value') ? '已标记今日售罄，明天自动恢复' : '已恢复售卖') : $this->fail('菜品不存在');
        }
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
     * 分类：新增/修改(名称、排序、启停、必点)
     * 必点：勾了必点的分类算一组，顾客至少从其中一个选一份收钱的菜才能下单（如麻辣烫店三选一），都下架或售罄时不要求
     */
    public function category_save()
    {
        $this->mustPost();
        $id = $this->int('id');
        $data = ['name'=>$this->str('name',20),'sort'=>$this->int('sort'),'status'=>$this->int('status') ? 1 : 0,'required'=>$this->int('required') ? 1 : 0];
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
        return $this->db->rows("select c.id,c.name,c.sort,c.status,c.required,(select count(*) from qd_dish d where d.category_id=c.id) as dish_num
            from qd_category c where c.shop_id=$this->sid order by c.sort,c.id");
    }

    /**
     * 规格/口味规范化：去掉没名字的分组和选项，最多 10 组、每组 20 个选项，加价 0~1000 元（分）
     * 格式与顾客端 api 的 cls_qindian::dishOptions()、代理后台的 clr_dish::options() 一致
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
