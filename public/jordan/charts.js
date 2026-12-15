import {all,qs} from './ui.js';

let mounted = [];

export function drawCharts(root) {
    mounted.forEach(chart=>chart.destroy());
    mounted=[];
    if(!globalThis.Chart)return;
    globalThis.Chart.defaults.font.family = getComputedStyle(document.documentElement).getPropertyValue('--site-font').trim();
    for(const figure of all('[data-chart]',root)) {
        const rows=JSON.parse(figure.dataset.chart);
        if(!rows.length)continue;
        const wrap=document.createElement('div');
        wrap.className='chart-canvas';
        wrap.style.minHeight=Math.max(120, rows.length*35+33)+'px';
        const canvas=document.createElement('canvas');
        canvas.setAttribute('aria-hidden','true');
        wrap.append(canvas);
        figure.append(wrap);
        const chart=new globalThis.Chart(canvas,{
            type:'bar',
            data:{labels:rows.map(([label])=>label),datasets:[{data:rows.map(([,value])=>value),backgroundColor:'#254d40',borderRadius:4,maxBarThickness:18}]},
            options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,animation:false,events:[],
                plugins:{legend:{display:false},tooltip:{enabled:false}},
                scales:{x:{beginAtZero:true,ticks:{maxTicksLimit:5,color:'#56615a'},grid:{color:'#e6e2da'}},y:{grid:{display:false},ticks:{color:'#202825',callback(index){const label=this.getLabelForValue(index);return label.length>20?label.slice(0,19)+'…':label;}}}}},
        });
        mounted.push(chart);
        qs('.bar-chart',figure).classList.add('chart-values');
    }
}
