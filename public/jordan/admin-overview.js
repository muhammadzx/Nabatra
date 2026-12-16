const root = document.querySelector('[data-overview]');
const canvas = root.querySelector('[data-periods]');
const buttons = root.querySelectorAll('[data-series]');
const labels = JSON.parse(canvas.dataset.periods);
const font = { family: getComputedStyle(root).fontFamily, size: 11 };
const accent = '#dba879';
let chart;

function render(index) {
    const data = JSON.parse(buttons[index].dataset.series);
    const label = ['Gross commissions', 'Bookings', 'New users'][index];
    const format = value => value.toLocaleString('en-US', { maximumFractionDigits: 3, minimumFractionDigits: index ? 0 : 3 }) + (index ? '' : ' JOD');
    buttons.forEach((button, i) => button.setAttribute('aria-pressed', i === index));
    root.querySelector('.ao-amount').textContent = format(data.reduce((a,b) => a+b,0));
    canvas.setAttribute('aria-label', label + '. ' + labels.map((date,i) => date+' '+format(data[i])).join(', '));
    chart?.destroy();
    const line = index !== 1;
    chart = new Chart(canvas, {
        type: line ? 'line' : 'bar',
        data: { labels, datasets: [{
            label, data, borderColor: index === 2 ? '#94b490' : accent,
            backgroundColor: line ? (index ? '#94b49025' : '#dba87925') : accent,
            fill: line, borderWidth: 2, pointBackgroundColor: index ? '#94b490' : accent,
            pointRadius: 3, borderRadius: 4, maxBarThickness: 38, tension: index === 2 ? .35 : 0
        }]},
        options: {
            responsive: true, maintainAspectRatio: false, animation: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: { legend: {display:false}, tooltip: { callbacks: { label: ctx => label+' · '+format(ctx.parsed.y) } } },
            scales: {
                x: {grid:{display:false}, ticks:{font,color:'#c2cabb',maxRotation:0,callback:i=>labels[i].split(' – ')[0]}},
                y: {beginAtZero:true,grid:{color:'#ffffff16'},ticks:{font,color:'#c2cabb',maxTicksLimit:4,precision:index ? 0 : 3}}
            }
        }
    });
}
buttons.forEach((button,i) => button.addEventListener('click', () => render(i)));
render(0);
const legend = [...root.querySelectorAll('[data-quantity]')];
const amounts = legend.map(item => Number(item.dataset.quantity));
const empty = !amounts.some(Boolean);
new Chart(root.querySelector('.ao-ring canvas'), {
    type:'doughnut',
    data:{ labels:legend.map(item => item.firstChild.textContent.trim()), datasets:[{
        data:empty ? [1] : amounts, backgroundColor:empty ? ['#435044'] : legend.map(item => item.style.getPropertyValue('--dot')),
        borderColor:'#222c26',borderWidth:2
    }]},
    options:{ animation:false, maintainAspectRatio:false,cutout:'67%',plugins:{legend:{display:false},tooltip:{enabled:!empty}} }
});
