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
        $where = 'where 1=1';
        $fields = array_column($res['fields'],null,'key');
        foreach ($res['filters'] ?? [] as $k){
            if(isset($f[$k]) && array_key_exists($f[$k],$fields[$k]['options'])){
                $where .= " and $k=".$this->db->quote($f[$k]);
            }
        }
        if(isset($f['kw']) && !empty($res['search'])){
            $like = $this->db->like($f['kw']);
            $where .= ' and ('.implode(' or ',array_map(fn($c)=>"$c::text ilike $like",$res['search'])).')';
        }
        $list = $this->db->select_page('bt_'.$res['table'],$where,'*',$res['order'] ?? 'order by id desc');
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
        $row = $id ? $this->db->select_one($res['table'],['id'=>$id]) : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->r = $r;
        $this->data->row = $row;
        $this->data->fields = $this->withOptions($res['fields'],$id);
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
        if($id && !$this->db->select_one($res['table'],['id'=>$id],'id')){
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
        if($r === 'area' && $this->db->select_one('area',['parent_id'=>$id],'id')){
            $this->fail('请先删除该区域下的子区域');
        }
        $n = $this->db->delete($res['table'],['id'=>$id]);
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
     * ref 字段的下拉选项：门店/配送员/一级区域/套餐
     */
    private function refOptions(string $ref, int $selfId): array
    {
        $rows = match($ref){
            'store'=>$this->db->select('store','where deleted_at is null order by id desc','id,name'),
            'deliveryer'=>$this->db->select('deliveryer','where deleted_at is null order by id desc','id,realname as name'),
            'area'=>$this->db->select('area','where parent_id=0 and id<>'.$selfId.' order by sort desc,id','id,name'),
            'meal_packet'=>$this->db->select('meal_packet','order by id desc','id,name'),
            default=>[],
        };
        $opts = [];
        foreach ($rows as $row){
            $opts[$row->id] = $row->name.' #'.$row->id;
        }
        return $opts;
    }

    private function withOptions(array $fields, int $selfId): array
    {
        foreach ($fields as &$f){
            if($f['type'] === 'ref'){
                $f['options'] = $this->refOptions($f['ref'],$selfId);
            }
        }
        return $fields;
    }

    /**
     * ref 字段保存前确认关联记录存在；区域只能挂在一级区域下且不能挂自己
     */
    private function checkRef(array $f, int $val, int $selfId): void
    {
        $table = $f['ref'];
        $where = match($table){
            'store','deliveryer'=>"where id=$val and deleted_at is null",
            'area'=>"where id=$val and parent_id=0 and id<>$selfId",
            default=>"where id=$val",
        };
        if(!$this->db->select_one($table,$where,'id')){
            $this->fail("「{$f['label']}」选择的记录不存在");
        }
        if($table === 'area' && $selfId && $this->db->select_one('area',['parent_id'=>$selfId],'id')){
            $this->fail('该区域下还有子区域，不能再挂到其它区域下');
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
            $col = $f['ref'] === 'deliveryer' ? 'realname' : 'name';
            foreach ($this->db->select($f['ref'],'where id in ('.implode(',',$ids).')',"id,$col as name") as $row){
                $names[$f['key']][$row->id] = $row->name;
            }
        }
        return $names;
    }
}
