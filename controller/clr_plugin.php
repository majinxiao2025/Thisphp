<?php
/**
 * 应用插件：列表类插件的通用增删改查 + 设置类插件
 * 资源和设置页都在 class/cls_plugin.php 里声明，?r=资源 / ?p=设置页
 * 2026-10-22
 */
class clr_plugin extends controller
{
    private cls_plugin $plugin;

    public function __construct()
    {
        parent::__construct();
        $this->plugin = inClass('plugin');
    }

    /**
     * /plugin 进入第一个有权限的插件页
     */
    public function index()
    {
        foreach ($this->plugin->menu() as $item){
            if($this->can($item['key'])){
                $this->location($item['url']);
            }
        }
        $this->need('plugin/none');
    }

    public function items()
    {
        [$r,$res] = $this->resource(is_string(get('r')) ? get('r') : '');
        $this->data->active = "plugin/$r";
        $f = $this->filters(array_merge(['kw'],$res['filters'] ?? []));
        $where = 'where 1=1'.$this->rowScope($res);
        $fields = array_column($res['fields'],null,'key');
        //ref 字段做筛选时(如打印机按所属商户)，下拉选项和合法值都取关联表
        foreach ($res['filters'] ?? [] as $k){
            if($fields[$k]['type'] === 'ref'){
                $fields[$k]['options'] = $this->refOptions($fields[$k],0);
            }
        }
        foreach ($res['filters'] ?? [] as $k){
            if(isset($f[$k]) && array_key_exists($f[$k],$fields[$k]['options'])){
                $where .= " and $k=".$this->db->quote($f[$k]);
            }
        }
        if(isset($f['kw']) && !empty($res['search'])){
            $like = $this->db->like($f['kw']);
            $where .= ' and ('.implode(' or ',array_map(fn($c)=>"$c::text ilike $like",$res['search'])).')';
        }
        $list = $this->db->select_page('qd_'.$res['table'],$where,'*',$res['order'] ?? 'order by id desc');
        $this->data->r = $r;
        $this->data->res = $res;
        $this->data->fields = $fields;
        $this->data->list = $list;
        $this->data->refNames = $this->refNames($res,$list);
        $this->data->f = $f;
        $this->data->query = http_build_query(['r'=>$r] + $f);
        $this->page_view($res['title'],'plugin/items');
    }

    public function edit()
    {
        [$r,$res] = $this->resource(is_string(get('r')) ? get('r') : '');
        if(!empty($res['readonly'])){
            $this->not404();
        }
        $this->data->active = "plugin/$r";
        $id = (int)get('id');
        $row = $id ? $this->db->select_one($res['table'],'where id='.$id.$this->rowScope($res)) : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->r = $r;
        $this->data->row = $row;
        $this->data->fields = $this->withOptions($res['fields'],$id);
        //新增时可用 ?字段=值 预填关联字段(如从某商户的打印机列表点「添加」)
        if(!$row){
            foreach ($this->data->fields as &$f){
                $v = get($f['key']);
                if($f['type'] === 'ref' && is_string($v) && isset($f['options'][$v])){
                    $f['default'] = $v;
                }
            }
            unset($f);
        }
        $this->page_view(($row ? '编辑' : '添加').$res['title'],'plugin/edit');
    }

    public function save()
    {
        $this->mustPost();
        [$r,$res] = $this->resource($this->str('r',30));
        if(!empty($res['readonly'])){
            $this->fail('只读数据不能修改');
        }
        $id = $this->int('id');
        if($id && !$this->db->select_one($res['table'],'where id='.$id.$this->rowScope($res),'id')){
            $this->fail('记录不存在');
        }
        [$values,$err] = inClass('setting')->clean($res['fields'],$_POST);
        if($err !== ''){
            $this->fail($err);
        }
        foreach ($res['fields'] as $f){
            if($f['type'] === 'ref' && $values[$f['key']] > 0){
                $this->checkRef($f,$values[$f['key']],$id);
            }
        }
        foreach ($res['unique'] ?? [] as $k){
            $dup = $this->db->select_one($res['table'],[$k=>$values[$k]],'id');
            if($dup && (int)$dup !== $id){
                $this->fail('该'.array_column($res['fields'],'label','key')[$k].'已经有记录了');
            }
        }
        if(!empty($values['start_at']) && !empty($values['end_at']) && $values['end_at'] <= $values['start_at']){
            $this->fail('结束时间必须晚于开始时间');
        }
        if(isset($values['start_time'],$values['end_time']) && $values['start_time'] !== '' && $values['end_time'] !== '' && $values['end_time'] <= $values['start_time']){
            $this->fail('结束时间必须晚于开始时间');
        }
        $values['updated_at'] = date('c');
        $id ? $this->db->update($res['table'],['id'=>$id],$values) : $this->db->insert($res['table'],$values);
        $this->echo_json(['url'=>"/plugin/items?r=$r"],'已保存');
    }

    public function del()
    {
        $this->mustPost();
        [$r,$res] = $this->resource($this->str('r',30));
        if(!empty($res['readonly'])){
            $this->fail('只读数据不能删除');
        }
        $id = $this->int('id');
        if(!empty($res['tree']) && $this->db->select_one($res['table'],['parent_id'=>$id],'id')){
            $this->fail('请先删除下级');
        }
        $n = $this->db->delete($res['table'],'where id='.$id.$this->rowScope($res));
        $n ? $this->echo_json([],'已删除') : $this->fail('记录不存在');
    }

    public function setting()
    {
        $p = is_string(get('p')) ? get('p') : '';
        $this->settingPerm($p);
        $this->data->active = "plugin/$p";
        $this->renderSetting($p,'/plugin/setting_save');
    }

    public function setting_save()
    {
        $this->mustPost();
        $p = $this->str('page',30);
        $this->settingPerm($p);
        $this->saveSetting($p);
    }

    /**
     * 取资源声明并校验权限，不存在 404
     * @return array [资源 key, 声明]
     */
    private function resource(string $r): array
    {
        $res = $this->plugin->resources()[$r] ?? null;
        if(!$res){
            $this->isAjax() ? $this->fail('插件不存在') : $this->not404();
        }
        $this->need("plugin/$r");
        return [$r,$res];
    }

    private function settingPerm(string $p): void
    {
        if(!isset($this->plugin->settings()[$p])){
            $this->isAjax() ? $this->fail('插件不存在') : $this->not404();
        }
        $this->need("plugin/$p");
    }

    /**
     * 多代理（2026-11-17）：按门店配置的插件（有 store_id 字段关联商户）只看得到、只能改本代理门店的记录；
     * 其它插件是全平台共用的，只有 1 号代理能进（controller::agentAllows()），不加条件
     */
    private function rowScope(array $res): string
    {
        foreach ($res['fields'] as $f){
            if($f['key'] === 'store_id' && ($f['ref'] ?? '') === 'shop'){
                return ' and store_id in '.$this->shopIds();
            }
        }
        return '';
    }

    /**
     * ref 字段显示用的列：配送员用 realname，声明了 ref_label 的用它，其余用 name
     */
    private function refLabel(array $f): string
    {
        return $f['ref_label'] ?? ($f['ref'] === 'deliveryer' ? 'realname' : 'name');
    }

    /**
     * ref 字段的查询条件：配送员排除已删除(门店取 qd_shop 全部)；ref_top 只能选一级且不能选自己
     */
    private function refWhere(array $f, int $selfId): string
    {
        //关联的商户、配送员只能选本代理的（多代理 2026-11-17）
        $w = match($f['ref']){
            'deliveryer'=>'deleted_at is null and '.$this->agentWhere(),
            'shop'=>'school_id in '.$this->schoolIds(),
            default=>'1=1',
        };
        if(!empty($f['ref_top'])){
            $w .= " and parent_id=0 and id<>$selfId";
        }
        return $w;
    }

    /**
     * ref 字段的下拉选项(最多 2000 条)
     */
    private function refOptions(array $f, int $selfId): array
    {
        $opts = [];
        foreach ($this->db->select($f['ref'],'where '.$this->refWhere($f,$selfId).' order by id desc limit 2000','id,'.$this->refLabel($f).' as name') as $row){
            $opts[$row->id] = $row->name.' #'.$row->id;
        }
        return $opts;
    }

    private function withOptions(array $fields, int $selfId): array
    {
        foreach ($fields as &$f){
            if($f['type'] === 'ref'){
                $f['options'] = $this->refOptions($f,$selfId);
            }
        }
        return $fields;
    }

    /**
     * ref 字段保存前确认关联记录存在；ref_top 的只能挂在一级下，且自己有下级时不能再挂到别处
     */
    private function checkRef(array $f, int $val, int $selfId): void
    {
        if(!$this->db->select_one($f['ref'],"where id=$val and ".$this->refWhere($f,$selfId),'id')){
            $this->fail("「{$f['label']}」选择的记录不存在");
        }
        if(!empty($f['ref_top']) && $selfId && $this->db->select_one($f['ref'],['parent_id'=>$selfId],'id')){
            $this->fail('该记录下还有下级，不能再挂到其它记录下');
        }
    }

    /**
     * 列表里 ref 字段显示名称：按列一次查出本页用到的 ID
     * @return array [字段 key => [id => 名称]]
     */
    private function refNames(array $res, array $list): array
    {
        $names = [];
        foreach ($res['fields'] as $f){
            if($f['type'] !== 'ref' || !isset($res['list'][$f['key']])){
                continue;
            }
            $ids = array_unique(array_filter(array_map(fn($row)=>(int)$row->{$f['key']},$list)));
            if(!$ids){
                continue;
            }
            foreach ($this->db->select($f['ref'],'where id in ('.implode(',',$ids).')','id,'.$this->refLabel($f).' as name') as $row){
                $names[$f['key']][$row->id] = $row->name;
            }
        }
        return $names;
    }
}
