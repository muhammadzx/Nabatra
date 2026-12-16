const canvas = document.querySelector('[data-finance-chart]');
const labels = JSON.parse(canvas.dataset.labels);
const series = JSON.parse(canvas.dataset.series);
const money = new Intl.NumberFormat('en-JO', {style:'currency',currency:'JOD'});
new Chart(canvas, {
    type:'line',
    data:{labels,datasets:[
        {label:'Commission revenue',data:series[0],borderColor:'#94b490',backgroundColor:'#94b49022',fill:true},
        {label:'Refunds & compensation',data:series[1],borderColor:'#e18c79',fill:false},
    ]},
    options:{
        responsive:true,maintainAspectRatio:false,
        interaction:{mode:'index',intersect:false},
        plugins:{legend:{labels:{color:'#c4cec2',usePointStyle:true}},tooltip:{callbacks:{
            label:item=>item.dataset.label+' · '+money.format(item.parsed.y)
        }}},
        scales:{
            x:{grid:{display:false},ticks:{color:'#c4cec2',maxRotation:0}},
            y:{beginAtZero:true,grid:{color:'#ffffff20'},ticks:{color:'#c4cec2'}},
        }
    }
});
