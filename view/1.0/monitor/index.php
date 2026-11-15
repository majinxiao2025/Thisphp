<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>亲点 · 实时监控</title>
<style>
:root{
  --bg:#070b16; --panel:rgba(18,28,52,.78); --line:rgba(80,140,255,.22); --text:#d8e4ff; --dim:#7f8db0;
  --blue:#3fa9ff; --cyan:#2ee6d6; --green:#3ddc84; --yellow:#ffc53d; --red:#ff4d4f; --brand:#ff3f3f;
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;background:var(--bg);color:var(--text);font-family:"PingFang SC","Microsoft YaHei",system-ui,sans-serif;overflow:hidden}
body{
  background:radial-gradient(ellipse at 50% -20%,rgba(40,90,200,.35),transparent 60%),
    linear-gradient(rgba(80,140,255,.05) 1px,transparent 1px) 0 0/40px 40px,
    linear-gradient(90deg,rgba(80,140,255,.05) 1px,transparent 1px) 0 0/40px 40px,var(--bg);
  display:flex;flex-direction:column;padding:0 1vw 1vh;font-size:clamp(12px,.78vw,26px)
}
.num{font-family:"DIN Alternate","Bahnschrift","Roboto Mono",monospace;font-variant-numeric:tabular-nums}
header{height:7vh;min-height:52px;display:flex;align-items:center;justify-content:space-between;position:relative}
header h1{position:absolute;left:50%;transform:translateX(-50%);font-size:1.9em;letter-spacing:.3em;font-weight:600;
  background:linear-gradient(180deg,#fff,#8fc3ff);-webkit-background-clip:text;color:transparent;white-space:nowrap}
header h1 b{color:var(--brand);-webkit-text-fill-color:var(--brand)}
header .side{display:flex;align-items:center;gap:1.2em;color:var(--dim)}
#clock{font-size:1.5em;color:var(--text)}
.dot{display:inline-block;width:.6em;height:.6em;border-radius:50%;background:var(--green);margin-right:.4em;box-shadow:0 0 8px currentColor;color:var(--green)}
.dot.bad{background:var(--red);color:var(--red);animation:blink 1s infinite}
button.tool{background:rgba(63,169,255,.12);border:1px solid var(--line);color:var(--text);padding:.35em .9em;border-radius:4px;cursor:pointer;font:inherit}
button.tool:hover{background:rgba(63,169,255,.25)}
button.tool.on{border-color:var(--cyan);color:var(--cyan)}
button.tool.warn{border-color:var(--red);color:#fff;background:rgba(255,77,79,.35);animation:blink 1s infinite}

#banner{display:none;margin-bottom:.8vh;padding:.6em 1em;border-radius:6px;background:rgba(255,77,79,.15);border:1px solid var(--red);
  color:#ffb3b3;font-size:1.2em;align-items:center;gap:1em;animation:glow 1.2s infinite}
#banner.show{display:flex}
#banner b{color:#fff;background:var(--red);padding:.1em .6em;border-radius:4px;white-space:nowrap}
#banner span{overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
@keyframes glow{50%{box-shadow:0 0 24px rgba(255,77,79,.6)}}
@keyframes blink{50%{opacity:.25}}

.kpis{display:grid;grid-template-columns:repeat(9,minmax(0,1fr));gap:.6vw;height:12vh;min-height:90px;margin-bottom:1vh}
.kpi{min-width:0;background:var(--panel);border:1px solid var(--line);border-radius:6px;padding:.8em 1em;position:relative;overflow:hidden}
.kpi::before{content:"";position:absolute;left:0;top:0;width:3px;height:100%;background:var(--c,var(--blue))}
.kpi .label{color:var(--dim)}
.kpi .value{font-size:2.3em;line-height:1.25;color:#fff;font-weight:600}
.kpi .value small{font-size:.45em;color:var(--dim);margin-left:.2em;font-weight:400}
.kpi .cmp{color:var(--dim);font-size:.9em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.kpi.mp{background:linear-gradient(135deg,rgba(46,230,214,.12),var(--panel))}
.up{color:var(--green)}.down{color:var(--red)}

/* minmax(0,…)：列宽按比例分，不会被长店名之类的文字撑出屏幕 */
main{flex:1;min-height:0;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.55fr) minmax(0,1.1fr);gap:.8vw}
.col{display:grid;gap:1vh;min-height:0;min-width:0}
.col.l{grid-template-rows:1fr 1.25fr}
.col.c{grid-template-rows:1.1fr 1fr}
.split{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:.8vw;min-height:0}
/* 最近访问 */
.visitors{flex:1;min-height:0;overflow:hidden;display:flex;flex-direction:column;gap:.15em}
.vrow{display:flex;align-items:center;gap:.5em;padding:.28em .2em;border-bottom:1px dashed rgba(80,140,255,.12);white-space:nowrap}
.vrow.new{animation:flash 2.5s}
.vrow .num{color:var(--dim);flex:none}
.vrow .av{width:1.6em;height:1.6em;border-radius:50%;flex:none;object-fit:cover;background:#22335a;display:inline-flex;align-items:center;justify-content:center;font-size:.8em;color:var(--dim)}
.vrow .who{flex:1 1 40%;min-width:3em;overflow:hidden;text-overflow:ellipsis}
.vrow .what{flex:0 1 auto;max-width:55%;min-width:0;overflow:hidden;text-overflow:ellipsis;color:var(--dim)}
.col.r{grid-template-rows:1fr 1fr 1fr}
.panel{background:var(--panel);border:1px solid var(--line);border-radius:6px;padding:.7em .9em;display:flex;flex-direction:column;min-height:0;min-width:0;overflow:hidden;position:relative}
.panel::after{content:"";position:absolute;inset:-1px;border-radius:6px;pointer-events:none;
  background:linear-gradient(var(--cyan),var(--cyan)) 0 0/14px 2px no-repeat,linear-gradient(var(--cyan),var(--cyan)) 0 0/2px 14px no-repeat,
  linear-gradient(var(--cyan),var(--cyan)) 100% 100%/14px 2px no-repeat,linear-gradient(var(--cyan),var(--cyan)) 100% 100%/2px 14px no-repeat}
.panel h2{font-size:1.1em;font-weight:500;margin-bottom:.4em;display:flex;justify-content:space-between;align-items:center;gap:.5em;color:#fff;white-space:nowrap}
.panel h2 em{overflow:hidden;text-overflow:ellipsis;min-width:0}
.panel h2::before{content:"";width:4px;height:1em;background:var(--blue);margin-right:.5em;border-radius:2px}
.panel h2 .t{flex:1}
.panel h2 em{font-style:normal;color:var(--dim);font-size:.85em;font-weight:400}
.chart{flex:1;min-height:0}

/* 实时订单 */
.orders{flex:1;min-height:0;overflow:hidden}
.orders table{width:100%;border-collapse:collapse;table-layout:fixed}
/* 时间、金额、状态固定宽度，商家和送达按剩下的宽度分，放不下省略 */
.orders col.c-t{width:4.6em}.orders col.c-a{width:4.4em}.orders col.c-s{width:4.9em}.orders col.c-p{width:24%}
.orders th{color:var(--dim);font-weight:400;text-align:left;padding:.3em .4em;border-bottom:1px solid var(--line)}
.orders td{padding:.38em .4em;border-bottom:1px dashed rgba(80,140,255,.12);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.orders th{white-space:nowrap;overflow:hidden}
.orders tr.new td{animation:flash 2.5s}
@keyframes flash{0%{background:rgba(46,230,214,.35)}100%{background:transparent}}
.tag{display:inline-block;padding:0 .35em;border-radius:3px;font-size:.85em;border:1px solid currentColor;max-width:100%;overflow:hidden;text-overflow:ellipsis;vertical-align:middle}
.s0{color:var(--dim)}.s1{color:var(--yellow)}.s2{color:var(--blue)}.s3{color:var(--cyan)}.s4{color:var(--green)}.s9{color:var(--red)}

/* 告警 */
.alerts{flex:1;min-height:0;overflow-y:auto;display:flex;flex-direction:column;gap:.45em;scrollbar-width:thin}
.alert{padding:.45em .7em;border-radius:4px;border-left:3px solid var(--yellow);background:rgba(255,197,61,.08)}
.alert.critical{border-color:var(--red);background:rgba(255,77,79,.12);animation:glow 1.6s infinite}
.alert .at{color:#fff;overflow-wrap:anywhere}
.alert.critical .at{color:#ffb3b3}
.alert .ad{color:var(--dim);font-size:.9em;margin-top:.15em;overflow:hidden;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.alerts::-webkit-scrollbar,.printers::-webkit-scrollbar{width:4px}
.alerts::-webkit-scrollbar-thumb,.printers::-webkit-scrollbar-thumb{background:rgba(80,140,255,.3);border-radius:2px}
.ok{flex:1;display:flex;align-items:center;justify-content:center;flex-direction:column;color:var(--green);gap:.4em;font-size:1.2em}
.ok i{font-style:normal;font-size:2.4em;line-height:1}
#alertCount{color:#fff;background:var(--red);border-radius:10px;padding:0 .55em;font-size:.85em;display:none}

/* 服务器 */
.srv{flex:1;min-height:0;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));grid-template-rows:minmax(0,1fr) auto;gap:.3em}
.srv .g{min-height:0;min-width:0}
.srv .facts{grid-column:1/-1;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.35em .6em;color:var(--dim);font-size:.88em;line-height:1.35}
.srv .facts span{display:flex;flex-direction:column;min-width:0}
.srv .facts b{color:var(--text);font-weight:400;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

/* 打印机 */
.pr-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.5em;margin-bottom:.5em}
.pr-stats div{background:rgba(63,169,255,.08);border-radius:4px;padding:.25em .5em;text-align:center;color:var(--dim);font-size:.9em;white-space:nowrap}
.pr-stats b{display:block;font-size:1.7em;line-height:1.2;color:#fff;font-weight:600}
.pr-stats .on b{color:var(--green)}
.pr-stats .off b{color:var(--red)}
.printers{flex:1;min-height:0;overflow-y:auto;overflow-x:hidden;display:grid;grid-template-columns:repeat(auto-fill,minmax(7.5em,1fr));gap:.35em;align-content:start;scrollbar-width:thin}
.pr{display:flex;align-items:center;gap:.4em;padding:.25em .45em;background:rgba(63,169,255,.06);border-radius:3px;overflow:hidden;min-width:0}
.pr span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pr .dot{flex:none}
.pr.offline .dot{background:var(--red);color:var(--red)}
.pr.offline{background:rgba(255,77,79,.1)}
.pr.unknown .dot{background:var(--dim);color:var(--dim);box-shadow:none}
.pr.disabled{opacity:.45;text-decoration:line-through}
.pr.disabled .dot{background:#555;color:#555;box-shadow:none}

#mask{position:fixed;inset:0;background:rgba(7,11,22,.88);display:none;align-items:center;justify-content:center;flex-direction:column;gap:1em;font-size:1.4em;z-index:9}
#mask.show{display:flex}
#mask a{color:var(--blue)}
</style>
</head>
<body>
<header>
  <div class="side"><span id="clock" class="num">--:--:--</span><span id="date"></span></div>
  <h1><b>亲点</b> · 实时监控</h1>
  <div class="side">
    <span><i class="dot" id="liveDot"></i><span id="liveText">连接中</span></span>
    <button class="tool" id="soundBtn" title="打开后：新订单「叮咚」、商家接单「嘟嘟」、骑手取餐转配送「嘀↗」、订单完成「哆咪嗦」，出现新的严重告警响三声急促的「嘀」">🔕 声音</button>
    <button class="tool" id="fsBtn">⛶ 全屏</button>
  </div>
</header>

<div id="banner"><b>严重告警</b><span id="bannerText"></span></div>

<section class="kpis">
  <div class="kpi" style="--c:var(--blue)"><div class="label">今日订单</div><div class="value num" id="k-orders">-</div><div class="cmp" id="c-orders"></div></div>
  <div class="kpi" style="--c:var(--brand)"><div class="label">今日成交额</div><div class="value num" id="k-gmv">-</div><div class="cmp" id="c-gmv"></div></div>
  <div class="kpi" style="--c:var(--cyan)"><div class="label">客单价</div><div class="value num" id="k-avg">-</div><div class="cmp" id="c-avg"></div></div>
  <div class="kpi" style="--c:var(--green)"><div class="label">下单人数</div><div class="value num" id="k-users">-</div><div class="cmp" id="c-users"></div></div>
  <div class="kpi" style="--c:var(--yellow)"><div class="label">进行中</div><div class="value num" id="k-active">-</div><div class="cmp" id="c-active"></div></div>
  <div class="kpi" style="--c:var(--red)"><div class="label">今日取消</div><div class="value num" id="k-canceled">-</div><div class="cmp" id="c-canceled"></div></div>
  <div class="kpi mp" style="--c:var(--cyan)"><div class="label">小程序打开</div><div class="value num" id="k-opens">-</div><div class="cmp" id="c-opens"></div></div>
  <div class="kpi mp" style="--c:var(--cyan)"><div class="label">访问人数</div><div class="value num" id="k-visitors">-</div><div class="cmp" id="c-visitors"></div></div>
  <div class="kpi mp" style="--c:var(--green)"><div class="label">当前在线 <span style="font-size:.8em">(5分钟内)</span></div><div class="value num" id="k-online">-</div><div class="cmp" id="c-online"></div></div>
</section>

<main>
  <div class="col l">
    <div class="panel"><h2><span class="t">今日订单状态</span><em>按付款时间</em></h2><div class="chart" id="statusChart"></div></div>
    <div class="panel"><h2><span class="t">进店 / 下单 TOP10</span><em>今日</em></h2><div class="chart" id="shopChart"></div></div>
  </div>
  <div class="col c">
    <div class="panel"><h2><span class="t">下单趋势</span><em>每 10 分钟付款单数 · 小程序打开次数（右轴）</em></h2><div class="chart" id="trendChart"></div></div>
    <div class="split">
      <div class="panel"><h2><span class="t">实时订单</span><em id="recentNote"></em></h2>
        <div class="orders"><table><colgroup><col class="c-t"><col><col class="c-p"><col class="c-a"><col class="c-s"></colgroup><thead><tr><th>时间</th><th>商家</th><th>送达</th><th>金额</th><th>状态</th></tr></thead><tbody id="recent"></tbody></table></div>
      </div>
      <div class="panel"><h2><span class="t">最近访问</span><em>小程序打开 / 进店</em></h2><div class="visitors" id="visitors"></div></div>
    </div>
  </div>
  <div class="col r">
    <div class="panel"><h2><span class="t">告警</span><span id="alertCount"></span></h2><div class="alerts" id="alerts"></div></div>
    <div class="panel"><h2><span class="t">服务器</span><em id="uptime"></em></h2>
      <div class="srv">
        <div class="g" id="gCpu"></div><div class="g" id="gMem"></div><div class="g" id="gDisk"></div><div class="g" id="gLoad"></div>
        <div class="facts">
          <span>接口<b id="f-api">-</b></span><span>定时任务<b id="f-cron">-</b></span><span>PHP 进程<b id="f-fpm">-</b></span><span>数据库连接<b id="f-db">-</b></span>
          <span>下载<b id="f-rx">-</b></span><span>上传<b id="f-tx">-</b></span><span>交换分区<b id="f-swap">-</b></span><span>数据库大小<b id="f-dbsize">-</b></span>
        </div>
      </div>
    </div>
    <div class="panel"><h2><span class="t">打印机</span><em id="prNote">离线的排在前面</em></h2>
      <div class="pr-stats"><div>总数<b id="pr-total">-</b></div><div class="on">在线<b id="pr-on">-</b></div><div class="off">离线<b id="pr-off">-</b></div></div>
      <div class="printers" id="printers"></div>
    </div>
  </div>
</main>

<div id="mask"><div id="maskText"></div></div>

<script src="<?=h($this->asset('js/echarts.min.js'))?>"></script>
<script>
(function(){
  'use strict';
  var REFRESH = 10000;
  var STATUS = {0:'待支付',1:'待接单',2:'已接单',3:'配送中',4:'已完成',9:'已取消'};
  var STATUS_COLOR = {1:'#ffc53d',2:'#3fa9ff',3:'#2ee6d6',4:'#3ddc84',9:'#ff4d4f',0:'#7f8db0'};
  var $ = function(id){return document.getElementById(id);};
  var esc = function(s){return String(s == null ? '' : s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});};
  var yuan = function(fen){return (fen/100).toFixed(2);};
  var bigYuan = function(fen){var y=fen/100; return y >= 10000 ? (y/10000).toFixed(2)+'<small>万元</small>' : y.toFixed(2)+'<small>元</small>';};
  var bytes = function(b){var u=['B','KB','MB','GB','TB'],i=0; while(b>=1024&&i<4){b/=1024;i++;} return b.toFixed(i?1:0)+u[i];};
  var store = {get:function(k){try{return localStorage.getItem(k);}catch(e){return null;}},set:function(k,v){try{localStorage.setItem(k,v);}catch(e){}}};

  // ---------- 时钟 ----------
  var liveOk = false; // 最近一次取数据成功：右上角「实时」时间跟着时钟每秒走；取数据失败时显示失败次数
  function tick(){
    var d = new Date(), p = function(n){return n<10?'0'+n:n;};
    $('clock').textContent = p(d.getHours())+':'+p(d.getMinutes())+':'+p(d.getSeconds());
    if(liveOk) $('liveText').textContent = '实时 · '+$('clock').textContent;
    $('date').textContent = d.getFullYear()+'-'+p(d.getMonth()+1)+'-'+p(d.getDate())+' 周'+'日一二三四五六'[d.getDay()];
  }
  tick(); setInterval(tick,1000);

  // ---------- 图表 ----------
  var AXIS = {axisLine:{lineStyle:{color:'rgba(127,141,176,.4)'}},axisLabel:{color:'#7f8db0'},splitLine:{lineStyle:{color:'rgba(80,140,255,.08)'}}};
  var charts = {};
  function chart(id){ return charts[id] || (charts[id] = echarts.init($(id),null,{renderer:'canvas'})); }
  window.addEventListener('resize',function(){ for(var k in charts){ charts[k].resize(); } });
  // 图表字号跟页面字号一起按屏幕宽度缩放（1920 宽约 14px，2K 约 19px，4K 约 26px）
  function fs(){ return Math.max(11,Math.min(26,Math.round(window.innerWidth*0.0075))); }

  var labels = [];
  for(var i=0;i<144;i++){ var h=Math.floor(i/6), m=i%6*10; labels.push((h<10?'0':'')+h+':'+(m?m:'00')); }

  function drawTrend(t){
    var f = fs();
    chart('trendChart').setOption({
      grid:{left:40,right:40,top:30,bottom:26},
      tooltip:{trigger:'axis',backgroundColor:'rgba(10,18,36,.92)',borderColor:'#2a4a8a',textStyle:{color:'#d8e4ff'}},
      legend:{left:40,top:0,textStyle:{color:'#7f8db0',fontSize:f},itemWidth:14,itemHeight:6},
      xAxis:Object.assign({type:'category',data:labels,boundaryGap:false,axisLabel:{color:'#7f8db0',fontSize:f,interval:17}},{axisLine:AXIS.axisLine}),
      yAxis:[Object.assign({type:'value',minInterval:1},AXIS,{axisLabel:{color:'#7f8db0',fontSize:f}}),
        {type:'value',minInterval:1,splitLine:{show:false},axisLine:{show:false},axisLabel:{color:'#2ee6d6',fontSize:f}}],
      series:[
        {name:'小程序打开',type:'bar',yAxisIndex:1,data:t.opens,barWidth:'60%',itemStyle:{color:'rgba(46,230,214,.35)'},z:1},
        {name:'上周同日',type:'line',data:t.lastWeek,smooth:true,symbol:'none',lineStyle:{width:1,type:'dashed',color:'#7f8db0'}},
        {name:'昨天',type:'line',data:t.yesterday,smooth:true,symbol:'none',lineStyle:{width:1.5,color:'#3fa9ff'},itemStyle:{color:'#3fa9ff'}},
        {name:'今天',type:'line',data:t.today,smooth:true,symbol:'none',lineStyle:{width:2.5,color:'#ff3f3f'},itemStyle:{color:'#ff3f3f'},
          areaStyle:{color:new echarts.graphic.LinearGradient(0,0,0,1,[{offset:0,color:'rgba(255,63,63,.45)'},{offset:1,color:'rgba(255,63,63,0)'}])},
          markPoint:t.today.length?{symbol:'circle',symbolSize:8,itemStyle:{color:'#fff',shadowBlur:10,shadowColor:'#ff3f3f'},label:{show:false},data:[{coord:[t.today.length-1,t.today[t.today.length-1]]}]}:undefined}
      ]
    });
  }

  function drawStatus(s){
    var data = [], total = 0;
    [1,2,3,4,9].forEach(function(k){ var n = s[k]||0; total += n; data.push({name:STATUS[k],value:n,itemStyle:{color:STATUS_COLOR[k]}}); });
    var f = fs();
    chart('statusChart').setOption({
      tooltip:{trigger:'item',formatter:'{b}：{c} 单（{d}%）'},
      legend:{orient:'vertical',right:4,top:'center',textStyle:{color:'#d8e4ff',fontSize:f},itemWidth:10,itemHeight:10,
        formatter:function(name){ var d = data.filter(function(x){return x.name===name;})[0]; return name+'  '+(d?d.value:0); }},
      title:{text:String(total),subtext:'今日付款',left:'33%',top:'38%',textAlign:'center',
        textStyle:{color:'#fff',fontSize:f*2.2,fontFamily:'DIN Alternate,Bahnschrift,monospace'},subtextStyle:{color:'#7f8db0',fontSize:f}},
      series:[{type:'pie',radius:['52%','74%'],center:['34%','50%'],data:data,label:{show:false},
        itemStyle:{borderColor:'#0b1224',borderWidth:3},emphasis:{scale:true,scaleSize:6}}]
    });
  }

  // 进店人数和下单数并排：进店多、下单少的店一眼看出来
  function drawShops(list){
    var f = fs(), rev = list.slice().reverse();
    chart('shopChart').setOption({
      grid:{left:6,right:30,top:22,bottom:4,containLabel:true},
      legend:{right:0,top:0,textStyle:{color:'#7f8db0',fontSize:f},itemWidth:12,itemHeight:8},
      tooltip:{trigger:'axis',axisPointer:{type:'shadow'},formatter:function(p){var d=rev[p[0].dataIndex];
        return esc(d.name)+'<br>进店 '+d.users+' 人（'+d.visits+' 次）<br>下单 '+d.n+' 单 ¥'+yuan(d.amount)+(d.users?'<br>转化 '+Math.round(d.n/d.users*100)+'%':'');}},
      xAxis:{type:'value',show:false},
      yAxis:{type:'category',data:rev.map(function(d){return d.name.length>8?d.name.slice(0,8)+'…':d.name;}),axisLine:{show:false},axisTick:{show:false},axisLabel:{color:'#d8e4ff',fontSize:f}},
      series:[
        {name:'进店人数',type:'bar',data:rev.map(function(d){return d.users;}),barGap:'10%',barWidth:'32%',
          itemStyle:{borderRadius:[0,6,6,0],color:new echarts.graphic.LinearGradient(1,0,0,0,[{offset:0,color:'#2ee6d6'},{offset:1,color:'rgba(46,230,214,.2)'}])},
          label:{show:true,position:'right',color:'#2ee6d6',fontSize:f*0.9}},
        {name:'下单数',type:'bar',data:rev.map(function(d){return d.n;}),barWidth:'32%',
          itemStyle:{borderRadius:[0,6,6,0],color:new echarts.graphic.LinearGradient(1,0,0,0,[{offset:0,color:'#ff3f3f'},{offset:1,color:'rgba(255,63,63,.2)'}])},
          label:{show:true,position:'right',color:'#ff8a8a',fontSize:f*0.9}}
      ],
      graphic:list.length?[]:[{type:'text',left:'center',top:'middle',style:{text:'今天还没有人进店',fill:'#7f8db0',fontSize:f*1.2}}]
    },true);
  }

  // ---------- 小程序访问 ----------
  function drawVisits(v){
    $('k-opens').innerHTML = v.opens+'<small>次</small>';
    cmp('c-opens',v.opens,v.opens_y);
    $('k-visitors').innerHTML = v.users+'<small>人</small>';
    cmp('c-visitors',v.users,v.users_y);
    $('k-online').innerHTML = v.online+'<small>人</small>';
    $('c-online').textContent = '今日进店 '+v.shop_visits+' 次';
  }
  var seenVisit = {}, firstVisits = true;
  function drawVisitors(list){
    $('visitors').innerHTML = list.length ? list.map(function(v){
      var isNew = !firstVisits && !seenVisit[v.id];
      seenVisit[v.id] = 1;
      var who = v.uid ? (v.name || '用户 #'+v.uid) : '未登录访客';
      var av = v.avatar ? '<img class="av" src="'+esc(v.avatar)+'" alt="">' : '<span class="av">'+esc((v.name||'客').slice(0,1))+'</span>';
      var what = v.kind === 1 ? '打开小程序' : '进店 '+esc(v.shop);
      return '<div class="vrow'+(isNew?' new':'')+'"><span class="num">'+esc(v.time)+'</span>'+av+'<span class="who">'+esc(who)
        +(v.ordered?' <span class="tag s4">已下单</span>':'')+'</span><span class="what">'+what+'</span></div>';
    }).join('') : '<div class="ok" style="color:var(--dim)">还没有访问记录</div>';
    firstVisits = false;
  }

  function gauge(id,name,pct,detail){
    var f = fs(), c = pct >= 90 ? '#ff4d4f' : pct >= 75 ? '#ffc53d' : '#2ee6d6';
    chart(id).setOption({
      series:[{type:'gauge',startAngle:220,endAngle:-40,min:0,max:100,radius:'92%',center:['50%','55%'],
        progress:{show:true,width:f*0.7,itemStyle:{color:c,shadowBlur:8,shadowColor:c}},
        axisLine:{lineStyle:{width:f*0.7,color:[[1,'rgba(80,140,255,.15)']]}},
        axisTick:{show:false},splitLine:{show:false},axisLabel:{show:false},pointer:{show:false},anchor:{show:false},
        title:{offsetCenter:[0,'62%'],color:'#7f8db0',fontSize:f},
        detail:{offsetCenter:[0,'5%'],fontSize:f*1.5,color:'#fff',fontFamily:'DIN Alternate,Bahnschrift,monospace',formatter:function(){return detail;}},
        data:[{value:pct,name:name}]}]
    });
  }

  // ---------- 数字 ----------
  // invert：越少越好的指标（取消数），减少显示绿色
  function cmp(id,now,before,suffix,invert){
    var el = $(id);
    if(before == null){ el.textContent=''; return; }
    var diff = now - before;
    var cls = (diff > 0) !== !!invert ? 'up' : 'down';
    el.innerHTML = '昨天此时 '+esc(suffix ? suffix(before) : before)+(diff ? ' <span class="'+cls+'">'+(diff>0?'▲':'▼')+(before?Math.abs(Math.round(diff/before*100))+'%':'')+'</span>' : '');
  }
  function drawKpi(k){
    $('k-orders').innerHTML = k.orders+'<small>单</small>';
    cmp('c-orders',k.orders,k.orders_y);
    $('k-gmv').innerHTML = bigYuan(k.gmv);
    cmp('c-gmv',k.gmv,k.gmv_y,function(v){return '¥'+yuan(v);});
    // 客单价按今天付款、没取消的订单算（成交额只算已完成的，不能拿来除）
    var avg = k.orders - k.canceled ? Math.round(k.paid_amount/(k.orders-k.canceled)) : 0;
    var avgY = k.orders_y - k.canceled_y ? Math.round(k.paid_amount_y/(k.orders_y-k.canceled_y)) : 0;
    $('k-avg').innerHTML = yuan(avg)+'<small>元</small>';
    cmp('c-avg',avg,avgY,function(v){return '¥'+yuan(v);});
    $('k-users').innerHTML = k.users+'<small>人</small>';
    cmp('c-users',k.users,k.users_y);
    $('k-active').innerHTML = k.active+'<small>单</small>';
    $('c-active').textContent = '今日已完成 '+k.finished+' 单';
    $('k-canceled').innerHTML = k.canceled+'<small>单</small>';
    cmp('c-canceled',k.canceled,k.canceled_y,null,true);
  }

  // ---------- 实时订单 ----------
  var seen = {}, firstLoad = true;
  function drawRecent(list){
    var html = '', fresh = 0;
    list.forEach(function(o){
      var isNew = !firstLoad && !seen[o.id];
      seen[o.id] = 1;
      if(isNew) fresh++;
      var way = o.pickup ? '自取' : esc(o.place || '外卖');
      if(o.booked) way = '预约 · '+way;
      var st = STATUS[o.status] || o.status;
      if(o.refund === 1) st += ' · 退款中';
      html += '<tr'+(isNew?' class="new"':'')+'><td class="num">'+esc(o.time)+'</td><td title="'+esc((o.serial?'#'+o.serial+' ':'')+o.shop)+'">'+esc(o.shop)+'</td><td title="'+way+'">'+way+
        '</td><td class="num">¥'+yuan(o.amount)+'</td><td><span class="tag s'+o.status+'">'+esc(st)+'</span></td></tr>';
    });
    $('recent').innerHTML = html || '<tr><td colspan="5" style="text-align:center;color:var(--dim);padding:2em">最近两天没有订单</td></tr>';
    $('recentNote').textContent = '最近 '+list.length+' 单';
    firstLoad = false;
    // 来了新的付款订单（10 秒内来几单都只响一次）
    if(fresh){ console.log('[monitor] 新订单',fresh,'单，声音',soundOn?(audio?audio.state:'未解锁'):'关'); if(soundOn) ding(); }
  }

  // ---------- 告警 ----------
  var known = null, soundOn = store.get('monitorSound') === '1';
  // 按钮三种状态：🔕 声音关 / 🔔 声音开 / 声音开着但浏览器还没允许出声（页面打开或刷新后没点过页面）时红色闪烁「点这里启用声音」
  function audioReady(){ return !!audio && audio.state === 'running'; }
  function setSoundBtn(){
    var b = $('soundBtn'), locked = soundOn && !audioReady();
    b.textContent = !soundOn ? '🔕 声音关' : locked ? '⚠ 点这里启用声音' : '🔔 声音开';
    b.classList.toggle('on',soundOn && !locked);
    b.classList.toggle('warn',locked);
  }
  setSoundBtn();
  setInterval(setSoundBtn,2000);
  var audio = null;
  $('soundBtn').onclick = function(){
    // 声音开着但还没解锁时，点按钮是「启用」，不是关掉
    if(soundOn && !audioReady()){ unlockAudio(); ding(); setTimeout(setSoundBtn,300); return; }
    soundOn = !soundOn; store.set('monitorSound',soundOn?'1':'0');
    if(soundOn){ unlockAudio(); ding(); } // 打开时响一声新订单的「叮咚」试听，同时解锁浏览器的自动播放限制
    setTimeout(setSoundBtn,300);
  };
  // 新订单提示音：柔和的「叮咚」两声，和告警的急促「嘀嘀嘀」区分开
  // 订单提示音（都用柔和的正弦波，和告警的急促方波区分开），同一次刷新有几种动静就排队依次响，不叠在一起
  var TONES = {
    order:   [[0,1318.5,.9],[0.22,1046.5,.9]],            // 新订单：叮咚
    accept:  [[0,880,.25],[0.18,880,.35]],                 // 商家接单：嘟嘟
    deliver: [[0,659.3,.3],[0.16,987.8,.5]],               // 骑手取餐、转成配送中：嘀↗
    finish:  [[0,523.3,.35],[0.14,659.3,.35],[0.28,784,.7]] // 订单完成：哆咪嗦
  };
  var toneAt = 0;
  function play(kind){
    try{
      audio = audio || new (window.AudioContext||window.webkitAudioContext)();
      var start = Math.max(audio.currentTime + 0.02, toneAt), end = start;
      TONES[kind].forEach(function(n){
        var o = audio.createOscillator(), g = audio.createGain(), t = start + n[0];
        o.type='sine'; o.frequency.value = n[1]; o.connect(g); g.connect(audio.destination);
        g.gain.setValueAtTime(0.0001,t); g.gain.exponentialRampToValueAtTime(0.35,t+0.02); g.gain.exponentialRampToValueAtTime(0.0001,t+n[2]);
        o.start(t); o.stop(t+n[2]+0.05);
        end = Math.max(end, t+n[2]);
      });
      toneAt = end + 0.25;
    }catch(e){}
  }
  function ding(){ play('order'); }
  // 接单、转配送、完成：一次刷新（10 秒）里同一种动静不管几单只响一次
  var since = 0;
  function drawEvents(ev){
    if(!ev) return;
    since = ev.ts;
    if(ev.accepted || ev.picked || ev.finished) console.log('[monitor] 接单',ev.accepted,'转配送',ev.picked,'完成',ev.finished);
    if(!soundOn) return;
    if(ev.accepted) play('accept');
    if(ev.picked) play('deliver');
    if(ev.finished) play('finish');
  }
  // 浏览器规定：页面打开或刷新后要先在页面上点一下才能出声音；声音开着时点屏幕任意位置就解锁
  function unlockAudio(){
    try{ audio = audio || new (window.AudioContext||window.webkitAudioContext)(); if(audio.state === 'suspended') audio.resume().then(setSoundBtn); }catch(e){}
  }
  document.addEventListener('click',function(){ if(soundOn){ unlockAudio(); setTimeout(setSoundBtn,300); } });
  function beep(){
    try{
      audio = audio || new (window.AudioContext||window.webkitAudioContext)();
      [0,0.35,0.7].forEach(function(t){
        var o = audio.createOscillator(), g = audio.createGain();
        o.type='square'; o.frequency.value = 880; o.connect(g); g.connect(audio.destination);
        g.gain.setValueAtTime(0.12,audio.currentTime+t); g.gain.exponentialRampToValueAtTime(0.001,audio.currentTime+t+0.25);
        o.start(audio.currentTime+t); o.stop(audio.currentTime+t+0.26);
      });
    }catch(e){}
  }
  function drawAlerts(list){
    var crit = list.filter(function(a){return a.level==='critical';});
    var cur = {}, fresh = false;
    list.forEach(function(a){ cur[a.key]=1; if(known && !known[a.key] && a.level==='critical') fresh = true; });
    known = cur;
    if(fresh && soundOn) beep();
    $('alerts').innerHTML = list.length ? list.map(function(a){
      return '<div class="alert '+a.level+'"><div class="at">'+(a.level==='critical'?'⚠ ':'')+esc(a.title)+'</div>'+(a.detail?'<div class="ad" title="'+esc(a.detail)+'">'+esc(a.detail)+'</div>':'')+'</div>';
    }).join('') : '<div class="ok"><i>✓</i>一切正常</div>';
    var c = $('alertCount'); c.style.display = list.length ? 'inline-block' : 'none'; c.textContent = list.length;
    c.style.background = crit.length ? 'var(--red)' : 'var(--yellow)'; c.style.color = crit.length ? '#fff' : '#000';
    setBanner(crit.length ? crit.length+' 条：'+crit.map(function(a){return a.title;}).join('；') : '');
  }
  var bannerLocal = '';
  function setBanner(text){
    var t = bannerLocal || text;
    $('banner').classList.toggle('show',!!t);
    $('bannerText').textContent = t;
  }

  // ---------- 服务器 ----------
  var last = null;
  function drawServer(s){
    var now = Date.now(), cpuPct = null, rx = null, tx = null;
    if(last && s.cpu && last.cpu){
      var dt = s.cpu.total - last.cpu.total, di = s.cpu.idle - last.cpu.idle;
      if(dt > 0) cpuPct = Math.max(0,Math.min(100,Math.round((1-di/dt)*100)));
      var sec = (now - last.at)/1000;
      if(sec > 0 && s.net && last.net){ rx = (s.net.rx-last.net.rx)/sec; tx = (s.net.tx-last.net.tx)/sec; }
    }
    last = {cpu:s.cpu,net:s.net,at:now};
    gauge('gCpu','CPU',cpuPct == null ? 0 : cpuPct,cpuPct == null ? '…' : cpuPct+'%');
    var mp = s.mem ? Math.round(s.mem.used/s.mem.total*100) : 0;
    gauge('gMem','内存',mp,mp+'%');
    var dp = s.disk ? Math.round(s.disk.used/s.disk.total*100) : 0;
    gauge('gDisk','磁盘',dp,dp+'%');
    var lp = Math.round(s.load[0]/s.cores*100);
    gauge('gLoad','负载 ('+s.cores+'核)',Math.min(100,lp),s.load[0].toFixed(2));
    $('f-api').innerHTML = s.api.ok ? '<span class="up">'+s.api.ms+'ms</span>' : '<span class="down">失败 '+s.api.code+'</span>';
    $('f-cron').innerHTML = s.cronAge == null ? '<span class="down">无记录</span>' : s.cronAge > 180 ? '<span class="down">'+Math.floor(s.cronAge/60)+' 分钟前</span>' : '<span class="up">'+s.cronAge+' 秒前</span>';
    $('f-fpm').textContent = s.fpm;
    $('f-db').textContent = s.db.active+' / '+s.db.conn;
    $('f-rx').textContent = rx == null ? '…' : bytes(rx)+'/s';
    $('f-tx').textContent = tx == null ? '…' : bytes(tx)+'/s';
    $('f-swap').textContent = s.swap && s.swap.total ? bytes(s.swap.used)+'/'+bytes(s.swap.total) : '无';
    $('f-dbsize').textContent = bytes(s.db.size);
    var d = Math.floor(s.uptime/86400), h = Math.floor(s.uptime%86400/3600);
    $('uptime').textContent = '已运行 '+(d?d+' 天 ':'')+h+' 小时';
  }

  function drawPrinters(all){
    // 商户已删除、自动停用的打印机（disabled）灰色划线排最后，不算进总数、在线、离线
    var disabled = all.filter(function(p){return p.state==='disabled';}).length;
    var list = all.filter(function(p){return p.state!=='disabled';});
    var on = list.filter(function(p){return p.state==='online';}).length;
    // 离线的排前面
    var order = {offline:0,unknown:1,online:2,disabled:3};
    all = all.slice().sort(function(a,b){return order[a.state]-order[b.state];});
    $('printers').innerHTML = all.map(function(p){
      var tip = p.shop+' '+p.sn+(p.state==='disabled'?'（商户已删除，已停用）':'');
      return '<div class="pr '+p.state+'" title="'+esc(tip)+'"><i class="dot"></i><span>'+esc(p.shop)+'</span></div>';
    }).join('');
    var off = list.filter(function(p){return p.state==='offline';}).length, unknown = list.length - on - off;
    $('pr-total').textContent = list.length;
    $('pr-on').textContent = on;
    $('pr-off').textContent = off;
    // 状态超过 5 分钟没刷新的（定时任务没跑或芯烨云查不通）单独提示
    $('prNote').textContent = (unknown ? unknown+' 台状态未知' : '离线的排在前面')+(disabled ? '；另有 '+disabled+' 台已停用（商户已删除）' : '');
  }

  // ---------- 取数据 ----------
  var fails = 0, timer = null;
  function load(){
    var xhr = new XMLHttpRequest();
    xhr.open('GET','/monitor/data?since='+since+'&_='+Date.now());
    xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
    xhr.timeout = 15000;
    xhr.onload = function(){
      if(xhr.status === 401 || xhr.status === 403){
        $('mask').classList.add('show');
        $('maskText').innerHTML = xhr.status === 401 ? '登录已失效，<a href="/login">重新登录</a>后回到本页' : '只有超级管理员能查看监控';
        return;
      }
      var res; try{ res = JSON.parse(xhr.responseText); }catch(e){ res = null; }
      if(!res || res.result !== 'success'){ return fail(); }
      fails = 0; bannerLocal = '';
      $('liveDot').classList.remove('bad'); liveOk = true; $('liveText').textContent = '实时 · '+$('clock').textContent;
      var d = res.data;
      [function(){drawKpi(d.kpi);},function(){drawStatus(d.status);},function(){drawTrend(d.trend);},function(){drawShops(d.shops);},
       function(){drawRecent(d.recent);},function(){drawVisits(d.visits);},function(){drawVisitors(d.visitors);},function(){drawServer(d.server);},function(){drawPrinters(d.printers);},function(){drawAlerts(d.alerts);},function(){drawEvents(d.events);}]
        .forEach(function(fn){ try{ fn(); }catch(e){ console.error(e); } });
    };
    xhr.onerror = xhr.ontimeout = fail;
    xhr.onloadend = function(){ clearTimeout(timer); timer = setTimeout(load,REFRESH); };
    xhr.send();
  }
  function fail(){
    fails++;
    liveOk = false;
    $('liveDot').classList.add('bad'); $('liveText').textContent = '连接失败 ×'+fails;
    // 连着失败 2 次（约 20 秒）才报，避免网络抖一下就报警
    if(fails >= 2){
      bannerLocal = '监控数据取不到（已连续失败 '+fails+' 次）：总后台或服务器可能出问题了';
      setBanner('');
      if(fails === 2 && soundOn) beep();
    }
  }
  load();

  // ---------- 全屏 ----------
  $('fsBtn').onclick = function(){
    if(document.fullscreenElement){ document.exitFullscreen(); } else { document.documentElement.requestFullscreen().catch(function(){}); }
  };
  document.addEventListener('fullscreenchange',function(){ $('fsBtn').textContent = document.fullscreenElement ? '退出全屏' : '⛶ 全屏'; });
})();
</script>
</body>
</html>
