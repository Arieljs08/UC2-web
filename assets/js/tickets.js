// assets/js/tickets.js
// Modulo D: pantalla de listado, creacion, gestion de estados/tecnico, comentarios y enlace al acta PDF.

let usuarioActual = null;
let todosLosTickets = [];
let ticketActual = null;

const modalNuevo = new bootstrap.Modal(document.getElementById('modalNuevo'));
const modalDetalle = new bootstrap.Modal(document.getElementById('modalDetalle'));

function esc(texto) {
    const div = document.createElement('div');
    div.textContent = texto ?? '';
    return div.innerHTML;
}

function fmtFecha(iso) {
    if (!iso) return '—';
    const d = new Date(iso);
    return Number.isNaN(d.getTime()) ? iso : d.toLocaleString('es-EC', { dateStyle: 'short', timeStyle: 'short' });
}

function badgeSemaforo(color) {
    const clases = {
        'Verde': 'bg-success',
        'Amarillo': 'bg-warning text-dark',
        'Rojo': 'bg-danger',
    };
    return `<span class="badge ${clases[color] || 'bg-secondary'}">${esc(color || '—')}</span>`;
}

function badgeEstado(estado) {
    const clases = {
        'Abierto': 'bg-danger',
        'En Proceso': 'bg-warning text-dark',
        'Resuelto': 'bg-primary',
        'Cerrado': 'bg-success',
    };
    return `<span class="badge ${clases[estado] || 'bg-secondary'}">${esc(estado)}</span>`;
}

function mostrarAlerta(mensaje, tipo = 'danger') {
    const el = document.getElementById('alerta');
    el.className = `alert alert-${tipo}`;
    el.textContent = mensaje;
}

function ocultarAlerta() {
    document.getElementById('alerta').className = 'alert d-none';
}

function mostrarAlertaDetalle(mensaje, tipo = 'danger') {
    const el = document.getElementById('alertaDetalle');
    el.className = `alert alert-${tipo} py-2 small`;
    el.textContent = mensaje;
}

function ocultarAlertaDetalle() {
    document.getElementById('alertaDetalle').className = 'alert d-none';
}

async function verificarSesion() {
    const res = await fetch('api/auth.php');
    if (res.status === 401) {
        window.location.href = 'index.html';
        return null;
    }
    const data = await res.json();
    usuarioActual = data.usuario;
    document.getElementById('nombreUsuario').textContent = usuarioActual.nombre;
    if (usuarioActual.rol === 'admin') {
        document.getElementById('navDashboard').classList.remove('d-none');
    }
    return usuarioActual;
}

function renderTabla() {
    const q = document.getElementById('buscador').value.trim().toLowerCase();
    const est = document.getElementById('filtroEstado').value;
    const pri = document.getElementById('filtroPrioridad').value;

    const filtrados = todosLosTickets.filter(t => {
        if (est && t.estado !== est) return false;
        if (pri && t.prioridad !== pri) return false;
        if (q) {
            const texto = `${t.numero} ${t.activo_codigo} ${t.titulo}`.toLowerCase();
            if (!texto.includes(q)) return false;
        }
        return true;
    });

    const tbody = document.getElementById('tablaTickets');
    document.getElementById('totalTickets').textContent = `Mostrando ${filtrados.length} de ${todosLosTickets.length} tickets`;

    if (filtrados.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No hay tickets que coincidan con el filtro.</td></tr>';
        return;
    }

    tbody.innerHTML = filtrados.map(t => `
        <tr>
            <td class="fw-bold">${esc(t.numero)}</td>
            <td><code>${esc(t.activo_codigo)}</code></td>
            <td>${esc(t.titulo)}</td>
            <td>${esc(t.prioridad)}</td>
            <td>${badgeEstado(t.estado)}</td>
            <td>${badgeSemaforo(t.semaforo)}</td>
            <td class="small">${esc(fmtFecha(t.fecha_limite))}</td>
            <td class="text-end">
                <button class="btn btn-sm btn-outline-secondary" onclick="abrirDetalle('${esc(t._id)}')">
                    <i class="bi bi-eye me-1"></i>Ver
                </button>
                ${usuarioActual?.rol === 'admin' && t.estado === 'Cerrado'
                    ? `<a href="api/acta_pdf.php?id=${encodeURIComponent(t._id)}" target="_blank" class="btn btn-sm btn-outline-dark ms-1" title="Acta PDF"><i class="bi bi-file-earmark-pdf"></i></a>`
                    : ''}
            </td>
        </tr>
    `).join('');
}

async function cargarTickets() {
    ocultarAlerta();
    const res = await fetch('api/tickets.php');
    if (res.status === 401) {
        window.location.href = 'index.html';
        return;
    }
    const data = await res.json();
    if (!res.ok) {
        mostrarAlerta(data.mensaje || 'Error al cargar los tickets.');
        return;
    }
    todosLosTickets = data.tickets || [];
    renderTabla();
}

function pintarDetalle(t) {
    ticketActual = t;
    document.getElementById('detTitulo').textContent = `${t.numero} — ${t.titulo}`;
    document.getElementById('detSubtitulo').textContent = `SLA: ${t.sla_horas} horas`;
    document.getElementById('detActivo').textContent = t.activo_codigo;
    document.getElementById('detPrioridad').textContent = t.prioridad;
    document.getElementById('detSemaforo').innerHTML = badgeSemaforo(t.semaforo);
    document.getElementById('detEstado').innerHTML = badgeEstado(t.estado);
    document.getElementById('detCreado').textContent = fmtFecha(t.creado_en);
    document.getElementById('detLimite').textContent = fmtFecha(t.fecha_limite);
    document.getElementById('detDescripcion').textContent = t.descripcion;

    const panelAdmin = document.getElementById('panelAdminDetalle');
    if (usuarioActual?.rol === 'admin') {
        panelAdmin.classList.remove('d-none');
        document.getElementById('selEstado').value = t.estado;
        document.getElementById('inputTecnicoId').value = t.tecnico_id || '';
        const btnActa = document.getElementById('btnActaPdf');
        if (t.estado === 'Cerrado') {
            btnActa.href = `api/acta_pdf.php?id=${encodeURIComponent(t._id)}`;
            btnActa.classList.remove('d-none');
        } else {
            btnActa.classList.add('d-none');
        }
    } else {
        panelAdmin.classList.add('d-none');
    }

    const histEl = document.getElementById('listaHistorial');
    const historial = t.historial_estados || [];
    histEl.innerHTML = historial.length
        ? historial.map(h => `<li class="list-group-item px-0 d-flex justify-content-between"><span><strong>${esc(h.estado)}</strong> — ${esc(h.por)}</span><span class="text-muted">${esc(fmtFecha(h.fecha))}</span></li>`).join('')
        : '<li class="list-group-item px-0 text-muted">Sin historial</li>';

    const comEl = document.getElementById('listaComentarios');
    const comentarios = t.comentarios || [];
    comEl.innerHTML = comentarios.length
        ? comentarios.map(c => `<div class="border rounded p-2 mb-2"><div class="d-flex justify-content-between small"><strong class="text-espe">${esc(c.autor)}</strong><span class="text-muted">${esc(fmtFecha(c.fecha))}</span></div><div class="small mt-1">${esc(c.texto)}</div></div>`).join('')
        : '<p class="small text-muted">Sin comentarios todavía.</p>';
}

window.abrirDetalle = async function (id) {
    ocultarAlertaDetalle();
    const res = await fetch(`api/tickets.php?id=${encodeURIComponent(id)}`);
    const data = await res.json();
    if (!res.ok) {
        mostrarAlerta(data.mensaje || 'No se pudo cargar el ticket.');
        return;
    }
    pintarDetalle(data);
    modalDetalle.show();
};

document.getElementById('btnNuevoTicket').addEventListener('click', () => {
    document.getElementById('formNuevoTicket').reset();
    document.getElementById('alertaNuevo').classList.add('d-none');
    modalNuevo.show();
});

document.getElementById('formNuevoTicket').addEventListener('submit', async (e) => {
    e.preventDefault();
    const alerta = document.getElementById('alertaNuevo');
    alerta.classList.add('d-none');

    const payload = {
        activo_codigo: document.getElementById('nuevoActivo').value.trim().toUpperCase(),
        titulo: document.getElementById('nuevoTitulo').value.trim(),
        prioridad: document.getElementById('nuevaPrioridad').value,
        descripcion: document.getElementById('nuevaDescripcion').value.trim(),
    };

    const res = await fetch('api/tickets.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!res.ok) {
        alerta.textContent = data.mensaje || 'No se pudo crear el ticket.';
        alerta.classList.remove('d-none');
        return;
    }
    modalNuevo.hide();
    await cargarTickets();
});

async function actualizarTicket(payload) {
    if (!ticketActual) return;
    ocultarAlertaDetalle();

    const res = await fetch(`api/tickets.php?id=${encodeURIComponent(ticketActual._id)}`, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!res.ok) {
        mostrarAlertaDetalle(data.mensaje || 'No se pudo actualizar el ticket.');
        return;
    }
    pintarDetalle(data);
    mostrarAlertaDetalle('Ticket actualizado correctamente.', 'success');
    await cargarTickets();
}

document.getElementById('btnGuardarEstado').addEventListener('click', () => {
    actualizarTicket({ estado: document.getElementById('selEstado').value });
});

document.getElementById('btnAsignarme').addEventListener('click', () => {
    if (!usuarioActual) return;
    document.getElementById('inputTecnicoId').value = usuarioActual.id;
    actualizarTicket({ tecnico_id: usuarioActual.id });
});

document.getElementById('btnGuardarTecnico').addEventListener('click', () => {
    const val = document.getElementById('inputTecnicoId').value.trim();
    actualizarTicket({ tecnico_id: val === '' ? null : val });
});

document.getElementById('btnEliminarTicket').addEventListener('click', async () => {
    if (!ticketActual || !confirm(`¿Eliminar el ticket ${ticketActual.numero}?`)) return;
    const res = await fetch(`api/tickets.php?id=${encodeURIComponent(ticketActual._id)}`, { method: 'DELETE' });
    const data = await res.json();
    if (!res.ok) {
        mostrarAlertaDetalle(data.mensaje || 'No se pudo eliminar el ticket.');
        return;
    }
    modalDetalle.hide();
    await cargarTickets();
});

document.getElementById('formComentario').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!ticketActual) return;
    ocultarAlertaDetalle();

    const input = document.getElementById('textoComentario');
    const texto = input.value.trim();
    if (!texto) return;

    const res = await fetch(`api/comentarios.php?ticket=${encodeURIComponent(ticketActual._id)}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ texto }),
    });
    const data = await res.json();
    if (!res.ok) {
        mostrarAlertaDetalle(data.mensaje || 'No se pudo enviar el comentario.');
        return;
    }
    input.value = '';
    await window.abrirDetalle(ticketActual._id);
});

document.getElementById('buscador').addEventListener('input', renderTabla);
document.getElementById('filtroEstado').addEventListener('change', renderTabla);
document.getElementById('filtroPrioridad').addEventListener('change', renderTabla);

document.getElementById('btnSalir').addEventListener('click', async () => {
    await fetch('api/auth.php', { method: 'DELETE' });
    window.location.href = 'index.html';
});

(async () => {
    const u = await verificarSesion();
    if (u) {
        await cargarTickets();
    }
})();
