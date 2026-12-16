const panel = document.querySelector('.tourist-admin');
const form = panel.querySelector('.ta-search');
form.querySelectorAll('select').forEach(select => select.onchange = () => form.requestSubmit());
form.querySelector('[name=q]').addEventListener('search', event => {
    if (!event.target.value && new URLSearchParams(location.search).get('q')) form.requestSubmit();
});
const dialog = panel.querySelector('dialog');
const editor = dialog.querySelector('form');
const status = editor.querySelector('select');
const save = editor.querySelector('button[disabled]');
panel.querySelectorAll('.ta-action').forEach(button => {
    button.onclick = () => {
        editor.action = button.dataset.action;
        dialog.querySelector('[data-account-name]').textContent = button.dataset.name;
        status.value = button.dataset.status;
        save.disabled = true;
        status.onchange = () => save.disabled = status.value === button.dataset.status;
        dialog.showModal();
    };
});
dialog.querySelector('[data-cancel]').onclick = () => dialog.close();
const canvas = panel.querySelector('[data-growth]');
const months = Object.entries(JSON.parse(canvas.dataset.growth));
const axis = {color:'#c3cbbd', font:{family:getComputedStyle(panel).fontFamily,size:12}};
const chart = new Chart(canvas, {
    type:'line',
    data:{labels:[],datasets:[{label:'New tourists',data:[],borderColor:'#dba777',pointBackgroundColor:'#dba777',pointRadius:4,borderWidth:3}]},
    options:{
        responsive:true,maintainAspectRatio:false,animation:false,
        layout:{padding:{left:6,right:8,top:6}},
        interaction:{intersect:false,mode:'index'},
        plugins:{legend:{display:false}},
        scales:{
            x:{grid:{display:false},border:{display:false},ticks:{...axis,maxRotation:0,callback(value){return this.getLabelForValue(value).split(' ')[0]}}},
            y:{beginAtZero:true,grid:{color:'#ffffff20'},border:{display:false,dash:[5,5]},ticks:{...axis,precision:0,maxTicksLimit:5}}
        }
    }
});
function updateGrowth(){
    const entries = months;
    chart.data.labels = entries.map(([month]) => month);
    chart.data.datasets[0].data = entries.map(([,count]) => count);
    canvas.setAttribute('aria-label','New tourists, '+entries.map(pair => pair.join(' ')).join(', '));
    chart.update();
}

updateGrowth();
