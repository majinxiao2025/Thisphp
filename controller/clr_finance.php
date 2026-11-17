<?php
/**
 * 财务(代理自己的账户)：交易记录 / 余额提现 / 账户明细
 * 代理账户在 qd_agent（多代理 2026-11-17 起按当前账号的 agent_id，不再固定 1），余额变动走 cls_account
 * 提现规则（费率、最低）和审核：1 号代理的超级管理员管自己的；其它代理的提现由平台总后台审核
 * 2026-10-22
 */
class clr_finance extends controller
{
    private array $cashTypes = ['wechat'=>'微信','alipay'=>'支付宝','bank'=>'银行卡'];

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * 交易记录：每笔订单代理的分账明细
     */
    public function index()
    {
        $this->need('finance/trade');
        $this->data->active = 'finance/trade';
        $dict = inClass('order');
        $f = $this->filters(['state','pay_type','start','end','kw']);
        $f['start'] = isset($f['start']) && $this->isDate($f['start']) ? $f['start'] : date('Y-m-d',strtotime('-30 days'));
        $f['end'] = isset($f['end']) && $this->isDate($f['end']) ? $f['end'] : date('Y-m-d');
        $where = 'where o.paid_at is not null and '.$this->orderScope('o').' and o.created_at >= '.$this->db->quote($f['start']).' and o.created_at < '.$this->db->quote($f['end']).'::date + 1';
        $where .= match($f['state'] ?? ''){
            'done'=>' and o.status=4',
            'canceled'=>' and o.status=9',
            'doing'=>' and o.status in (1,2,3,4)',
            default=>'',
        };
        if(isset($f['pay_type']) && isset($dict->payType[$f['pay_type']])){
            $where .= ' and o.pay_type='.$this->db->quote($f['pay_type']);
        }
        if(isset($f['kw'])){
            $where .= ' and o.order_no ilike '.$this->db->like($f['kw']);
        }
        //qd_order 金额单位分，换算成元给视图
        $this->data->list = $this->db->select_page('qd_order o',$where,
            'o.id,o.order_no,o.serial_no,o.type,o.status,o.pay_type,o.created_at,o.is_settled,
             round(o.agent_fee/100.0,2) as agent_fee,round(o.agent_delivery_income/100.0,2) as agent_delivery_income,round(o.agent_subsidy/100.0,2) as agent_subsidy,
             round(o.platform_fee/100.0,2) as platform_fee,round(o.deliveryer_fee/100.0,2) as deliveryer_fee,
             round((o.agent_fee+o.agent_delivery_income-o.agent_subsidy-o.platform_fee-o.deliveryer_fee)/100.0,2) as agent_income','order by o.id desc');
        $this->data->dict = $dict;
        $this->data->f = $f;
        $this->data->query = http_build_query($f);
        $this->page_view('交易记录');
    }

    /**
     * 余额提现：可提现金额、提现账户、申请表单、提现记录
     */
    public function cash()
    {
        $this->need('finance/cash');
        $this->data->active = 'finance/cash';
        $this->data->agent = $this->agent();
        $this->data->cashTypes = $this->cashTypes;
        $this->cashList('agent','qd_agent','s.name');
        //代理的提现由平台处理；1 号代理（平台自营）由它的超级管理员代为标记，其它代理在平台总后台审核
        $this->data->canHandle = (int)$this->admin()->is_super === 1 && $this->isMain();
        $this->page_view('余额提现');
    }

    /**
     * 保存提现账户和提现规则(规则只有超级管理员能改)
     */
    public function account_save()
    {
        $this->need('finance/cash');
        $this->mustPost();
        $type = $this->str('cash_type');
        if(!isset($this->cashTypes[$type])){
            $this->fail('请选择账户类型');
        }
        $data = ['cash_type'=>$type,'cash_account'=>$this->str('cash_account',64),'cash_name'=>$this->str('cash_name',50)];
        if($data['cash_account'] === '' || $data['cash_name'] === ''){
            $this->fail('请填写账号和真实姓名');
        }
        if((int)$this->admin()->is_super === 1 && $this->isMain()){
            $rate = $this->money('cash_fee_rate');
            if((float)$rate > 100){
                $this->fail('服务费率不能超过 100%');
            }
            $data += ['cash_fee_rate'=>$rate,'cash_fee_min'=>$this->money('cash_fee_min'),'cash_min'=>$this->money('cash_min')];
        }
        $this->db->update('agent',['id'=>$this->agentId()],$data);
        $this->echo_json([],'已保存');
    }

    /**
     * 申请提现：手续费 = max(金额 × 费率, 最低收取)
     */
    public function cash_apply()
    {
        $this->need('finance/cash');
        $this->mustPost();
        $agent = $this->agent();
        if($agent->cash_account === ''){
            $this->fail('请先完善提现账户');
        }
        $amount = $_POST['amount'] ?? '';
        if(!is_string($amount) || !preg_match('/^\d{1,9}(\.\d{1,2})?$/',$amount) || (float)$amount <= 0){
            $this->fail('提现金额格式不正确');
        }
        if((float)$amount < (float)$agent->cash_min){
            $this->fail('最低提现金额为 '.$agent->cash_min.' 元');
        }
        $fee = max(round((float)$amount*(float)$agent->cash_fee_rate/100,2),(float)$agent->cash_fee_min);
        if($fee >= (float)$amount){
            $this->fail('提现金额不足以支付手续费');
        }
        $err = inClass('account')->applyCash($this->db,'agent',$this->agentId(),number_format((float)$amount,2,'.',''),number_format($fee,2,'.',''),
            ['type'=>$agent->cash_type,'no'=>$agent->cash_account,'name'=>$agent->cash_name]);
        $err === '' ? $this->echo_json([],'已提交提现申请') : $this->fail($err);
    }

    public function cash_handle()
    {
        $this->need('finance/cash');
        $this->mustPost();
        if((int)$this->admin()->is_super !== 1 || !$this->isMain()){
            $this->fail('提现需由平台处理');
        }
        $this->mustOwn($this->ownCash('agent',$this->int('id')),'提现申请不存在');
        $err = inClass('account')->handleCash($this->db,'agent',$this->int('id'),$this->str('act') === 'pass',$this->str('remark'));
        $err === '' ? $this->echo_json([],'已处理') : $this->fail($err);
    }

    public function log()
    {
        $this->need('finance/log');
        $this->data->active = 'finance/log';
        $this->logList('agent','qd_agent','s.name');
        $this->page_view('账户明细','common/account_log');
    }

    private function agent(): object
    {
        $agent = $this->db->select_one('agent',['id'=>$this->agentId()]);
        if(!$agent){
            exit('平台账户未初始化，请先执行 sql/batch2.sql');
        }
        return $agent;
    }
}
