<?php
/**
 * 桌台与桌码（堂食扫码点餐，global_admin/sql/batch42_shop_table.sql）
 * 本店的桌台(qd_shop_table，shop_id = 店铺 id)增删改、启停，批量添加；每张桌一个小程序码（scene「t=桌台id」，打开 config->wechat->table_page）
 * 桌码只和桌台 id 有关，改桌号不用重新打印；删掉再加的桌台 id 变了，要重新打印
 * 顾客扫码下的单 qd_order.type='dinein'、table_no=桌号（由顾客端 api 写入），订单页和小票上显示桌号
 * 平台总后台按代理开通（qd_agent.dinein_on），没开通的店打不开这些页面、首页也没有入口
 * 堂食功能由平台在代理后台「堂食店」开关（qd_store.is_dinein）开通，没开通时这里也能先建桌台、打印桌码
 * 2026-11-20
 */
class clr_table extends controller
{
    private int $sid;

    public function __construct()
    {
        parent::__construct();
        $this->sid = $this->user()->shop->id;
        $this->data->tab = 'index';
        //平台没给本店的代理开通扫码点餐：整个功能不可见
        if(!$this->dineinAgent()){
            $this->not404();
        }
    }

    public function index()
    {
        $this->data->list = $this->tables();
        $this->data->dinein = (int)$this->db->select_one('store',"where id=$this->sid",'is_dinein') === 1;
        $this->data->back = '/';
        $this->page_view('桌台与桌码');
    }

    public function edit()
    {
        $id = (int)get('id');
        $row = $id ? $this->table($id) : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->back = '/table';
        $this->page_view($row ? '编辑桌台' : '添加桌台');
    }

    public function save()
    {
        $this->mustPost();
        $id = $this->int('id');
        if($id && !$this->table($id)){
            $this->fail('桌台不存在');
        }
        $data = [
            'name'=>$this->str('name',20),
            'seats'=>max(0,min(99,$this->int('seats'))),
            'sort'=>max(0,min(9999,$this->int('sort'))),
            'status'=>$this->int('status') ? 1 : 0,
            'updated_at'=>date('c'),
        ];
        $err = $this->checkName($data['name'],$id);
        if($err !== ''){
            $this->fail($err);
        }
        if($id){
            $this->db->update('shop_table',"where id=$id and shop_id=$this->sid",$data);
        }else{
            $this->db->insert('shop_table',['shop_id'=>$this->sid] + $data);
        }
        $this->echo_json(['url'=>'/table'],'已保存');
    }

    /**
     * 批量添加：前缀 + 起止编号，如 A1~A10；已有的桌号跳过
     */
    public function batch()
    {
        $this->mustPost();
        $prefix = $this->str('prefix',10);
        [$from,$to] = [$this->int('from'),$this->int('to')];
        if($from < 0 || $to < $from || $to - $from >= 100 || $to > 9999){
            $this->fail('编号填写有误，一次最多添加 100 张桌');
        }
        $sort = (int)$this->db->rows("select coalesce(max(sort),0) as m from qd_shop_table where shop_id=$this->sid")[0]->m;
        [$added,$skipped] = [0,0];
        for($n = $from; $n <= $to; $n++){
            $name = $prefix.$n;
            if($this->checkName($name,0) !== ''){
                $skipped++;
                continue;
            }
            $this->db->insert('shop_table',['shop_id'=>$this->sid,'name'=>$name,'sort'=>++$sort,'status'=>1]);
            $added++;
        }
        $this->echo_json(['url'=>'/table'],"已添加 $added 张桌".($skipped ? "，$skipped 个桌号已存在或不合规，已跳过" : ''));
    }

    /**
     * 列表上的启用开关
     */
    public function toggle()
    {
        $this->mustPost();
        if($this->str('field') !== 'status'){
            $this->fail('字段错误');
        }
        $on = $this->int('value') ? 1 : 0;
        $n = $this->db->update('shop_table','where id='.$this->int('id')." and shop_id=$this->sid",['status'=>$on,'updated_at'=>date('c')]);
        $n ? $this->echo_json([],$on ? '已启用，顾客扫码可以点餐' : '已停用，顾客扫这张桌的码不能点餐') : $this->fail('桌台不存在');
    }

    public function del()
    {
        $this->mustPost();
        $n = $this->db->delete('shop_table','where id='.$this->int('id')." and shop_id=$this->sid");
        $n ? $this->echo_json(['url'=>'/table'],'已删除') : $this->fail('桌台不存在');
    }

    /**
     * 一张桌的小程序码图片（PNG）；?dl=1 下载。生成过的缓存在临时目录，同一张桌不重复向微信要
     */
    public function qrcode()
    {
        $t = $this->table((int)get('id'));
        if(!$t){
            $this->not404();
        }
        $png = $this->code((int)$t->id);
        if($png === null){
            http_response_code(503);
            header('Content-Type: text/plain; charset=UTF-8');
            echo '桌码生成失败，请稍后再试或联系平台';
            exit;
        }
        header('Content-Type: image/png');
        header('Cache-Control: private, max-age=86400');
        if(get('dl')){
            $file = '桌码-'.$this->data->user->shop->name.'-'.$t->name.'.png';
            header("Content-Disposition: attachment; filename=\"table-{$t->id}.png\"; filename*=UTF-8''".rawurlencode($file));
        }
        echo $png;
        exit;
    }

    /**
     * 打印桌码：启用中的桌台（?id=只打一张），每张一个卡片，店名 + 桌号 + 码，浏览器打印或存 PDF 后剪开贴桌上
     * ?type=link 打印普通二维码（内容 config->wechat->table_link + 桌台 id，页面上用 qrcodejs 画），默认小程序码（2026-11-21）
     */
    public function codes()
    {
        $id = (int)get('id');
        $list = array_values(array_filter($this->tables(),fn($t)=>$id ? (int)$t->id === $id : (int)$t->status === 1));
        if($id && !$list){
            $this->not404();
        }
        $this->data->list = $list;
        $this->data->wechat = inClass('wechat')->enabled();
        $this->data->link = (string)($this->config->wechat->table_link ?? '');
        $this->data->type = get('type') === 'link' && $this->data->link !== '' ? 'link' : 'wxa';
        $this->data->id = $id;
        $this->data->title = '打印桌码';
        $this->view();
    }

    /**
     * 桌号：必填、不能有尖括号（会印在小票上），本店不能重复
     * @return string 错误提示，没问题返回空串
     */
    private function checkName(string $name, int $id): string
    {
        if($name === ''){
            return '请填写桌号';
        }
        if(preg_match('/[<>]/',$name)){
            return '桌号不能有尖括号';
        }
        if($this->db->select_one('shop_table',"where shop_id=$this->sid and name=".$this->db->quote($name)." and id<>$id",'id')){
            return '桌号「'.$name.'」已经有了';
        }
        return '';
    }

    /**
     * 小程序码，缓存在临时目录（文件名带页面和版本，配置改了自动重新生成）
     */
    private function code(int $id): ?string
    {
        $cfg = $this->config->wechat;
        $page = (string)($cfg->table_page ?? '');
        $file = sys_get_temp_dir().'/qindian_table_'.$id.'_'.md5($page.'|'.($cfg->env_version ?? '')).'.png';
        if(is_readable($file) && filesize($file) > 0){
            return (string)file_get_contents($file);
        }
        $wechat = inClass('wechat');
        if(!$wechat->enabled() || $page === ''){
            return null;
        }
        $png = $wechat->wxaCode('t='.$id,$page);
        if($png !== null){
            @file_put_contents($file,$png);
        }
        return $png;
    }

    /**
     * 本店所有桌台
     * @return object[]
     */
    private function tables(): array
    {
        return $this->db->select('shop_table',"where shop_id=$this->sid order by sort,id",'id,name,seats,sort,status');
    }

    /**
     * 本店的一张桌台，不是本店的返回 null
     */
    private function table(int $id): ?object
    {
        return $id > 0 ? $this->db->select_one('shop_table',"where id=$id and shop_id=$this->sid") : null;
    }
}
