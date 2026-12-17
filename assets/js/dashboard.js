// assets/js/dashboard.js
// Modulo E: carga las metricas desde api/dashboard.php y dibuja los 3 graficos con Chart.js.

let chartEstado = null;
let chartTecnico = null;
let chartSla = null;

function mostrarError(mensaje) {
    const alerta = document.getElementById('alerta');
    alerta.textContent = mensaje;
    alerta.classList.remove('d-none');
}

function ocultarError() {
    document.getElementById('alerta').classList.add('d-none');
}

async function verificarSesion() {
    const res = await fetch('api/auth.php');
    if (res.status === 401) {
        window.location.href = 'index.html';
        return null;
    }
    const data = await res.json();
    const u = data.usuario;
    document.getElementById('nombreUsuario').textContent = u.nombre;

    if (u.rol !== 'admin') {
        mostrarError('Solo los administradores/técnicos pueden ver el dashboard.');
        return null;
    }
    return u;
}

function coloresPorEstado(estados) {
    const mapa = {
        'Abierto': '#ef7b6c',
        'En Proceso': '#8da9c4',
        'Resuelto': '#4f83cc',
        'Cerrado': '#0b2545',
    };
    return estados.map(e => mapa[e] || '#6c757d');
}

function renderEstado(porEstado) {
    const ctx = document.getElementById('grafEstado');
    if (chartEstado) chartEstado.destroy();

    const labels = porEstado.map(i => i.estado);
    const values = porEstado.map(i => i.total);

    chartEstado = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels,
            datasets: [{
                data: values,
                backgroundColor: coloresPorEstado(labels),
                borderColor: '#fff',
                borderWidth: 3,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '65%',
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true } },
            },
        },
    });
}

function renderTecnico(porTecnico) {
    const ctx = document.getElementById('grafTecnico');
    if (chartTecnico) chartTecnico.destroy();

    chartTecnico = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: porTecnico.map(i => i.nombre),
            datasets: [{
                label: 'Tickets resueltos / cerrados',
                data: porTecnico.map(i => i.total),
                backgroundColor: '#13315c',
                borderRadius: 6,
                maxBarThickness: 55,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true, ticks: { precision: 0 } },
            },
            plugins: {
                legend: { display: false },
            },
        },
    });
}

function renderSlaSemanal(slaSemanal) {
    const ctx = document.getElementById('grafSla');
    if (chartSla) chartSla.destroy();

    chartSla = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: slaSemanal.map(i => `Semana ${i.semana}`),
            datasets: [
                {
                    label: 'Cumplidos',
                    data: slaSemanal.map(i => i.cumplidos),
                    backgroundColor: '#4f83cc',
                    borderRadius: 3,
                    maxBarThickness: 40,
                },
                {
                    label: 'Incumplidos',
                    data: slaSemanal.map(i => i.incumplidos),
                    backgroundColor: '#ef7b6c',
                    borderRadius: 3,
                    maxBarThickness: 40,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } },
            },
            plugins: {
                legend: { position: 'bottom' },
            },
        },
    });
}

async function cargarDashboard() {
    ocultarError();
    const res = await fetch('api/dashboard.php');
    if (res.status === 401) {
        window.location.href = 'index.html';
        return;
    }
    const data = await res.json();
    if (!res.ok) {
        mostrarError(data.mensaje || 'No se pudieron cargar las estadísticas.');
        return;
    }

    const r = data.resumen || {};
    document.getElementById('kpiTotal').textContent = r.total_tickets ?? 0;
    document.getElementById('kpiAbiertos').textContent = r.abiertos ?? 0;
    document.getElementById('kpiResueltos').textContent = r.resueltos_cerrados ?? 0;
    document.getElementById('kpiSla').textContent = `${r.cumplimiento_sla ?? 0}%`;

    renderEstado(data.por_estado || []);
    renderTecnico(data.por_tecnico || []);
    renderSlaSemanal(data.sla_semanal || []);
}

document.getElementById('btnSalir').addEventListener('click', async () => {
    await fetch('api/auth.php', { method: 'DELETE' });
    window.location.href = 'index.html';
});

document.getElementById('btnActualizar').addEventListener('click', cargarDashboard);

(async () => {
    const u = await verificarSesion();
    if (u) {
        await cargarDashboard();
    }
})();
