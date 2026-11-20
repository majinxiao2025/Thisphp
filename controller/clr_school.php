<?php
/**
 * 学校接口
 * 2026-10-22
 */
class clr_school extends controller
{
    private const FIELDS = 'id,name,delivery_minutes,slot_minutes';

    private cls_qindian $qindian;

    public function __construct()
    {
        parent::__construct();
        $this->qindian = inClass('qindian');
    }

    /**
     * 学校列表，含各校首页推荐菜品和送餐宿舍楼
     * GET /school/list
     */
    public function list(): void
    {
        $schools = $this->db->select('school','where status=1 order by sort,id',self::FIELDS);
        $recommends = $this->recommendsBySchool();
        $buildings = $this->buildingsBySchool();
        $data = [];
        foreach ($schools as $school){
            $data[] = $this->formatSchool($school,$recommends[$school->id] ?? [],$buildings[$school->id] ?? []);
        }
        $this->echo_json($data);
    }

    /**
     * 单个学校
     * GET /school/detail?id=1
     */
    public function detail(): void
    {
        $id = cls_qindian::toId(get('id'));
        $school = $id ? $this->db->select_one('school',"where id=$id and status=1",self::FIELDS) : null;
        if(!$school){
            $this->echo_error('学校不存在',404);
        }
        $this->echo_json($this->formatSchool($school,$this->recommendsBySchool($id)[$id] ?? [],$this->buildingsBySchool($id)[$id] ?? []));
    }

    /**
     * 学校输出格式，对应小程序 services/api.js 的 getSchools
     * @param object $school FIELDS 查询结果
     * @param array $recommends 本校推荐菜品
     * @param array $buildings 本校送餐宿舍楼
     * @return array
     */
    private function formatSchool(object $school, array $recommends, array $buildings): array
    {
        return [
            'id'=>(int)$school->id,
            'name'=>$school->name,
            'deliveryMinutes'=>(int)$school->delivery_minutes,
            'slotMinutes'=>(int)$school->slot_minutes,
            'recommends'=>$recommends,
            'buildings'=>$buildings,
        ];
    }

    //每个学校首页最多显示的推荐菜品数（一行 4 个）
    private const MAX_RECOMMENDS = 8;

    /**
     * 首页推荐菜品，按学校 id 分组：总后台菜品管理里打开了「推荐」的菜品（商户后台不能设置），按商家排序
     * @param int $schoolId 为 0 时查全部学校
     * @return array cls_qindian::dishCards() 的格式
     */
    private function recommendsBySchool(int $schoolId = 0): array
    {
        $shops = $this->qindian->shops($this->db,($schoolId ? "and s.school_id=$schoolId " : '').'and '.cls_qindian::NOT_DIRECT);
        $schoolOf = array_column($shops,'schoolId','id');
        $group = [];
        foreach ($this->qindian->dishCards($this->db,$shops,'and d.is_recommend=1') as $card){
            $sid = $schoolOf[$card['shopId']];
            if(count($group[$sid] ?? []) < self::MAX_RECOMMENDS){
                $group[$sid][] = $card;
            }
        }
        return $group;
    }

    /**
     * 送餐宿舍楼，按学校 id 分组
     * @param int $schoolId 为 0 时查全部学校
     * @return array
     */
    private function buildingsBySchool(int $schoolId = 0): array
    {
        $where = 'where status=1'.($schoolId ? " and school_id=$schoolId" : '');
        $rows = $this->db->select('building',"$where order by sort,id",'id,school_id,name,floors');
        $group = [];
        foreach ($rows as $row){
            $group[$row->school_id][] = [
                'id'=>(int)$row->id,
                'name'=>$row->name,
                'floors'=>(int)$row->floors,
            ];
        }
        return $group;
    }
}
