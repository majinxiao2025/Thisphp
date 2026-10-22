<?php
/**
 * 小程序管理 - 用户端：启动页1 / 启动页2 / 客服设置(字段见 cls_setting::pages())
 * 2026-10-22
 */
class clr_wxapp extends controller
{
    private array $pagePerm = ['start1'=>'wxapp/start1','start2'=>'wxapp/start2','service'=>'wxapp/service'];

    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $this->show('start1');
    }

    public function start2()
    {
        $this->show('start2');
    }

    public function service()
    {
        $this->show('service');
    }

    public function save()
    {
        $this->mustPost();
        $page = $this->str('page',30);
        if(!isset($this->pagePerm[$page])){
            $this->fail('页面错误');
        }
        $this->need($this->pagePerm[$page]);
        $this->saveSetting($page);
    }

    private function show(string $page): void
    {
        $this->need($this->pagePerm[$page]);
        $this->data->active = $this->pagePerm[$page];
        $this->renderSetting($page,'/wxapp/save');
    }
}
