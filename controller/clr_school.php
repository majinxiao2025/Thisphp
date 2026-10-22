<?php
/**
 * 学校接口
 * 2026-10-22
 */
class clr_school extends controller
{
    private const FIELDS = 'id,name,delivery_minutes,slot_minutes';

    public function __construct()
    {
        parent::__construct();
        inClass('qindian'); //加载 cls_qindian，下面用到它的静态方法
    }

    /**
     * 学校列表，含各校首页推荐商家和送餐宿舍楼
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
     * @param array $recommends 本校推荐商家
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

    /**
     * 推荐商家，按学校 id 分组；只包含平台状态正常的商家
     * @param int $schoolId 为 0 时查全部学校
     * @return array
     */
    private function recommendsBySchool(int $schoolId = 0): array
    {
        $shopTable = $this->db->tablePre.'shop';
        $where = "where shop_id in (select id from $shopTable where status=1)".($schoolId ? " and school_id=$schoolId" : '');
        $rows = $this->db->select('recommend',"$where order by sort,id",'school_id,shop_id,title,image');
        $group = [];
        foreach ($rows as $row){
            $group[$row->school_id][] = [
                'shopId'=>(int)$row->shop_id,
                'title'=>$row->title,
                'image'=>$row->image ?? '',
            ];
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
