<?php
/**
 * 收货地址接口：会员中心的地址簿，用户可以保存多个地址（给自己或别人点餐）
 * 所有接口都需要登录，请求头带 X-Token
 * 2026-10-22
 */
class clr_address extends controller
{
    //每个用户最多保存的地址数
    private const MAX_COUNT = 20;

    private int $uid;

    public function __construct()
    {
        parent::__construct();
        inClass('qindian'); //加载 cls_qindian，下面用到它的静态方法
        $uid = $this->tokenUid();
        if(!$uid){
            $this->echo_error('请先登录',401);
        }
        $this->uid = $uid;
    }

    /**
     * 我的收货地址，默认地址排在最前
     * available 为 false 表示宿舍楼或学校已停用，不能再用来下单
     * 手动填写的地址（选「其他地点」）：buildingId 为 0、floor 为 0、room 为空，buildingName 和 place 都是填写的地点
     * GET /address/list
     */
    public function list(): void
    {
        $address = $this->db->tablePre.'address';
        $building = $this->db->tablePre.'building';
        $school = $this->db->tablePre.'school';
        //uid 来自签名校验过的 token，是整数
        $rows = $this->db->fetch_object($this->db->query("select a.id,a.school_id,s.name as school_name,a.building_id,coalesce(b.name,a.place) as building_name,"
            ."a.floor,a.room,a.place,a.contact_name,a.contact_phone,a.is_default,(coalesce(b.status,1)=1 and s.status=1) as available "
            ."from $address a left join $building b on b.id=a.building_id join $school s on s.id=a.school_id "
            ."where a.user_id=$this->uid order by a.is_default desc,a.updated_at desc,a.id desc"));
        $this->echo_json(array_map(fn($row)=>[
            'id'=>(int)$row->id,
            'schoolId'=>(int)$row->school_id,
            'schoolName'=>$row->school_name,
            'buildingId'=>(int)$row->building_id,
            'buildingName'=>$row->building_name,
            'floor'=>(int)$row->floor,
            'room'=>$row->room ?? '',
            'place'=>$row->place ?? '',
            'name'=>$row->contact_name,
            'phone'=>$row->contact_phone,
            'isDefault'=>$row->is_default === 't',
            'available'=>$row->available === 't',
        ],$rows));
    }

    /**
     * 新增或修改收货地址，学校由宿舍楼决定；手动填写的地址传 schoolId 和 place（地点，2~50 个字），不传宿舍楼
     * POST /address/save
     * {"id": 1(修改时传), "buildingId": 1, "floor": 3, "room": "302", "name": "张同学", "phone": "13800000000", "isDefault": true}
     * {"schoolId": 1, "place": "图书馆一楼门口", "name": "张同学", "phone": "13800000000"}
     * 返回 {"id": 地址 id}
     */
    public function save(): void
    {
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $input = json();
        if(!is_object($input)){
            $this->echo_error('参数错误');
        }
        $id = null;
        if(isset($input->id)){
            $id = cls_qindian::toId($input->id);
            if(!$id || !$this->db->select_one('address',['id'=>$id,'user_id'=>$this->uid],'id')){
                $this->echo_error('地址不存在',404);
            }
        }

        $schoolTable = $this->db->tablePre.'school';
        if(isset($input->place)){
            //手动填写的地点
            $schoolId = cls_qindian::toId($input->schoolId ?? null);
            if(!$schoolId || !$this->db->select_one('school',"where id=$schoolId and status=1",'id')){
                $this->echo_error('请选择学校');
            }
            $place = cls_qindian::text($input->place,50);
            if($place === null || mb_strlen($place) < 2){
                $this->echo_error('请填写详细地点（2~50 个字）');
            }
            $location = ['school_id'=>$schoolId,'building_id'=>0,'floor'=>0,'room'=>'','place'=>$place];
        }else{
            $buildingId = cls_qindian::toId($input->buildingId ?? null);
            $building = $buildingId ? $this->db->select_one('building',
                "where id=$buildingId and status=1 and school_id in (select id from $schoolTable where status=1)",'id,school_id,floors') : null;
            if(!$building){
                $this->echo_error('请选择宿舍楼');
            }
            $floor = $input->floor ?? null;
            if(!is_int($floor) || $floor < 1 || $floor > (int)$building->floors){
                $this->echo_error('请选择楼层');
            }
            $room = cls_qindian::text($input->room ?? null,10);
            if(!$room){
                $this->echo_error('请填写房间号');
            }
            $location = ['school_id'=>(int)$building->school_id,'building_id'=>(int)$building->id,'floor'=>$floor,'room'=>$room,'place'=>''];
        }
        $name = cls_qindian::text($input->name ?? null,20);
        if(!$name){
            $this->echo_error('请填写联系人');
        }
        $phone = $input->phone ?? null;
        if(!is_string($phone) || !preg_match('/^1\d{10}$/',$phone)){
            $this->echo_error('请填写正确的手机号');
        }

        $count = (int)$this->db->select_count('address',"where user_id=$this->uid");
        if(!$id && $count >= self::MAX_COUNT){
            $this->echo_error('最多保存 '.self::MAX_COUNT.' 个地址');
        }
        //第一个地址自动设为默认
        $isDefault = ($input->isDefault ?? false) === true || $count === 0;

        $data = $location + [
            'contact_name'=>$name,
            'contact_phone'=>$phone,
            'updated_at'=>date('c'),
        ];
        //设为默认时先取消其他地址的默认，两步在同一个事务里
        $this->db->query('BEGIN');
        $ok = true;
        if($isDefault){
            $ok = $this->db->query('update '.$this->db->tablePre."address set is_default=false where user_id=$this->uid and is_default") !== false;
            $data['is_default'] = 't';
        }
        if($id){
            $ok = $ok && $this->db->update('address',['id'=>$id,'user_id'=>$this->uid],$data) === 1;
        }else{
            $ok = $ok && $this->db->insert('address',$data + ['user_id'=>$this->uid]) === 1;
            $id = (int)$this->db->getInsertId;
        }
        if(!$ok){
            $this->db->query('ROLLBACK');
            $this->echo_error('保存失败，请重试',500);
        }
        $this->db->query('COMMIT');
        $this->echo_json(['id'=>$id]);
    }

    /**
     * 删除收货地址；删掉的是默认地址时，把最近修改的一个设为默认
     * POST /address/delete  {"id": 1}
     */
    public function delete(): void
    {
        if($_SERVER['REQUEST_METHOD'] !== 'POST'){
            $this->echo_error('请求方式错误',405);
        }
        $id = cls_qindian::toId(json()->id ?? null);
        $isDefault = $id ? $this->db->select_one('address',['id'=>$id,'user_id'=>$this->uid],'is_default') : null;
        if($isDefault === null){
            $this->echo_error('地址不存在',404);
        }
        $address = $this->db->tablePre.'address';
        $this->db->query('BEGIN');
        $ok = $this->db->delete('address',['id'=>$id,'user_id'=>$this->uid]) === 1;
        if($ok && $isDefault === 't'){
            $ok = $this->db->query("update $address set is_default=true where id=(select id from $address where user_id=$this->uid order by updated_at desc,id desc limit 1)") !== false;
        }
        if(!$ok){
            $this->db->query('ROLLBACK');
            $this->echo_error('删除失败，请重试',500);
        }
        $this->db->query('COMMIT');
        $this->echo_json(null);
    }
}
