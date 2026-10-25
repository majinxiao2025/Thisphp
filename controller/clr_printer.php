<?php
/**
 * 打印机管理：本店的云打印机(qd_printer，store_id = 店铺 id)，只能操作自己店铺的
 * 机器号(sn)不能和别的店重复，防止把别人的打印机绑过来；密钥编辑时留空表示不改
 * 2026-10-25
 */
class clr_printer extends controller
{
    private int $sid;
    //品牌与代理后台「应用 → MQTT打印机」一致
    private array $brands = ['xinye'=>'芯烨云打印机','feie'=>'飞鹅云打印机','cloud'=>'云打印机'];

    public function __construct()
    {
        parent::__construct();
        $this->sid = $this->user()->shop->id;
        $this->data->tab = 'index';
        $this->data->brands = $this->brands;
    }

    public function index()
    {
        $this->data->list = $this->db->select('printer',"where store_id=$this->sid order by id",'id,sn,brand,name,copies,status');
        $this->data->back = '/';
        $this->page_view('打印机');
    }

    public function edit()
    {
        $id = (int)get('id');
        $row = $id ? $this->printer($id) : null;
        if($id && !$row){
            $this->not404();
        }
        $this->data->row = $row;
        $this->data->back = '/printer';
        $this->page_view($row ? '编辑打印机' : '添加打印机');
    }

    public function save()
    {
        $this->mustPost();
        $id = $this->int('id');
        $old = $id ? $this->printer($id) : null;
        if($id && !$old){
            $this->fail('打印机不存在');
        }
        $data = [
            'sn'=>$this->str('sn',64),
            'brand'=>$this->str('brand',20),
            'name'=>$this->str('name',50),
            'copies'=>$this->int('copies'),
            'status'=>$this->int('status') ? 1 : 0,
            'updated_at'=>date('c'),
        ];
        if(!preg_match('/^[A-Za-z0-9_-]{4,64}$/',$data['sn'])){
            $this->fail('请填写打印机底部标签上的机器号(字母和数字)');
        }
        if(!isset($this->brands[$data['brand']])){
            $this->fail('请选择打印机品牌');
        }
        if($data['copies'] < 1 || $data['copies'] > 9){
            $this->fail('打印联数 1~9');
        }
        if($this->db->select_one('printer','where sn='.$this->db->quote($data['sn'])." and id<>$id",'id')){
            $this->fail('这个机器号已经被绑定，如需换绑请联系平台');
        }
        $key = $this->str('printer_key',128);
        if($key !== '' || !$old){
            $data['printer_key'] = $key;
        }
        if($old){
            $this->db->update('printer',"where id=$id and store_id=$this->sid",$data);
        }else{
            $this->db->insert('printer',['store_id'=>$this->sid] + $data);
        }
        //芯烨云打印机要添加到平台的开发者账号下才能打印，保存时顺便添加；结果在列表页顶部提示
        $flash = $data['brand'] === 'xinye' ? $this->bind($data['sn'],$data['name']) : ['ok'=>true,'msg'=>'已保存（这个品牌暂不支持自动打印订单小票）'];
        $_SESSION['flash'] = $flash;
        $this->echo_json(['url'=>'/printer'],$flash['msg']);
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
        $n = $this->db->update('printer','where id='.$this->int('id')." and store_id=$this->sid",['status'=>$on,'updated_at'=>date('c')]);
        $n ? $this->echo_json([],$on ? '已启用' : '已停用') : $this->fail('打印机不存在');
    }

    public function del()
    {
        $this->mustPost();
        $n = $this->db->delete('printer','where id='.$this->int('id')." and store_id=$this->sid");
        $n ? $this->echo_json(['url'=>'/printer'],'已删除') : $this->fail('打印机不存在');
    }

    /**
     * 把芯烨云打印机添加到平台的开发者账号下(重复添加没关系)，再查一次状态确认是否已在账号下
     * @param string $sn
     * @param string $name 打印机名称，芯烨云后台里显示为「店名-名称」
     * @return array ['ok'=>bool,'msg'=>给商户看的提示]
     */
    private function bind(string $sn, string $name): array
    {
        $xpyun = inClass('xpyun');
        if(!$xpyun->enabled()){
            return ['ok'=>false,'msg'=>'已保存，但平台还没配置芯烨云账号，暂时不能打印，请联系平台'];
        }
        $res = $xpyun->addPrinters([['sn'=>$sn,'name'=>mb_substr($this->data->user->shop->name.($name !== '' ? '-'.$name : ''),0,50)]]);
        //能查到状态，说明打印机已经在平台账号下(包括以前就添加过的)
        $status = $xpyun->status($sn);
        if($status === null){
            $why = $res['data']['failMsg'][0] ?? ($res['msg'] ?? '芯烨云没有响应');
            return ['ok'=>false,'msg'=>'已保存，但没能添加到芯烨云（'.(is_scalar($why) ? $why : '未知原因').'），请核对机器号；还不行请联系平台'];
        }
        $text = [0=>'离线，请检查打印机电源和网络',1=>'在线',2=>'在线但有异常（可能缺纸）'][$status] ?? '状态未知';
        return ['ok'=>$status === 1,'msg'=>'已保存并添加到芯烨云，打印机当前'.$text];
    }

    /**
     * 本店的一台打印机，不是本店的返回 null
     */
    private function printer(int $id): ?object
    {
        return $id > 0 ? $this->db->select_one('printer',"where id=$id and store_id=$this->sid") : null;
    }
}
