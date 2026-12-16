// assets/js/movil.js  -  Modulo C: lectura del QR con un dispositivo externo (celular)
//
// El QR de cada activo guarda la URL  .../movil.html?codigo=ACT-LAB01-045
// 1. La camara del celular lee el QR y abre esta pagina.
// 2. Se consulta la API:  GET api/activos.php?codigo=...  (equipo + historial).
// 3. Desde aqui se levanta un ticket (POST api/tickets.php) o, si es tecnico,
//    se pasa un ticket a "En Proceso" (PATCH api/tickets.php?id=...).

const parametros = new URLSearchParams(window.location.search);
const codigo = (parametros.get('codigo') || '').trim().toUpperCase();
let usuario = null;

// ---------------------------------------------------------------- inicio
async function iniciar() {
    // 1) hay sesion? si no, al login y luego de vuelta a esta misma pagina
    const res = await fetch('api/auth.php');
    if (res.status === 401) {
        const volver = encodeURIComponent('movil.html' + window.location.search);
        window.location.href = `index.html?volver=${volver}`;
        return;
    }
    usuario = (await res.json()).usuario;
    document.getElementById('usuarioMovil').textContent = usuario.nombre;

    // 2) sin codigo en la URL: mostrar el buscador manual
    if (!codigo) {
        ocultar('cargando');
        mostrar('seccionBuscar');
        return;
    }

    await cargarEquipo();
}

// ---------------------------------------------------------------- equipo + historial
async function cargarEquipo() {
    const res = await fetch(`api/activos.php?codigo=${encodeURIComponent(codigo)}`);
    const data = await res.json();
    ocultar('cargando');

    if (!res.ok) {
        // 404: el QR no corresponde a ningun activo registrado
        alerta(data.mensaje || 'No se pudo consultar el equipo', 'danger');
        mostrar('seccionBuscar');
        return;
    }

    document.getElementById('eqCodigo').textContent = data.codigo;
    document.getElementById('eqTipo').textContent = data.tipo;
    document.getElementById('eqUbicacion').textContent = data.ubicacion;
    document.getElementById('eqModelo').textContent = `${data.marca} ${data.modelo}`;
    document.getElementById('eqSerie').textContent = data.serie || '—';
    document.getElementById('tkCodigo').textContent = data.codigo;

    const estado = document.getElementById('eqEstado');
    const colores = { 'Operativo': 'bg-success', 'En reparacion': 'bg-warning text-dark', 'De baja': 'bg-secondary' };
    estado.className = `badge ${colores[data.estado] || 'bg-light text-dark'}`;
    estado.textContent = data.estado === 'En reparacion' ? 'En reparación' : data.estado;

    pintarHistorial(data.historial || []);
    mostrar('seccionEquipo');
}

function pintarHistorial(tickets) {
    const lista = document.getElementById('listaHistorial');
    if (tickets.length === 0) {
        lista.innerHTML = '<p class="text-muted small">Este equipo no tiene fallas registradas.</p>';
        return;
    }

    const esTecnico = usuario.rol === 'admin';
    lista.innerHTML = tickets.map(t => {
        const clase = t.estado === 'Abierto' ? 'abierto'
                    : t.estado === 'En Proceso' ? 'proceso' : 'cerrado';
        // solo el tecnico/admin puede tomar un ticket abierto
        const boton = esTecnico && t.estado === 'Abierto'
            ? `<button class="btn btn-sm btn-warning mt-2 w-100" onclick="tomarTicket('${t._id}', '${esc(t.numero)}')">
                   <i class="bi bi-tools me-1"></i>Tomar ticket (pasar a En Proceso)</button>`
            : '';
        return `
            <div class="card ticket-item ${clase} shadow-sm mb-2">
                <div class="card-body py-2">
                    <div class="d-flex justify-content-between">
                        <strong>${esc(t.numero)}</strong>
                        <span class="badge bg-light text-dark">${esc(t.estado)}</span>
                    </div>
                    <div>${esc(t.titulo)}</div>
                    <div class="dato">${esc(t.prioridad)} · ${fecha(t.creado_en)}</div>
                    ${boton}
                </div>
            </div>`;
    }).join('');
}

// ---------------------------------------------------------------- reportar falla
document.getElementById('btnReportar').addEventListener('click', () => {
    mostrar('formTicket');
    ocultar('btnReportar');
    document.getElementById('tkTitulo').focus();
});

document.getElementById('btnCancelar').addEventListener('click', () => {
    ocultar('formTicket');
    mostrar('btnReportar');
});

document.getElementById('formTicket').addEventListener('submit', async e => {
    e.preventDefault();
    const boton = document.getElementById('btnEnviar');
    boton.disabled = true;

    const res = await fetch('api/tickets.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            activo_codigo: codigo,                       // precargado desde el QR
            titulo: document.getElementById('tkTitulo').value.trim(),
            descripcion: document.getElementById('tkDescripcion').value.trim(),
            prioridad: document.getElementById('tkPrioridad').value
        })
    });
    const data = await res.json();
    boton.disabled = false;

    if (res.status === 201) {
        alerta(`Ticket ${data.numero} creado. Debe atenderse antes de ${fecha(data.fecha_limite)}.`, 'success');
        document.getElementById('formTicket').reset();
        ocultar('formTicket');
        mostrar('btnReportar');
        cargarEquipo(); // refresca el historial
    } else {
        alerta(data.mensaje || 'No se pudo crear el ticket', 'danger');
    }
});

// ---------------------------------------------------------------- tomar ticket (tecnico)
async function tomarTicket(id, numero) {
    const res = await fetch(`api/tickets.php?id=${encodeURIComponent(id)}`, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ estado: 'En Proceso', tecnico_id: usuario.id })
    });
    const data = await res.json();

    if (res.ok) {
        alerta(`${numero} ahora está En Proceso y asignado a ti.`, 'success');
        cargarEquipo();
    } else {
        alerta(data.mensaje || 'No se pudo actualizar el ticket', 'danger');
    }
}

// ---------------------------------------------------------------- buscar a mano
document.getElementById('formBuscar').addEventListener('submit', e => {
    e.preventDefault();
    const valor = document.getElementById('codigoManual').value.trim().toUpperCase();
    if (valor) window.location.href = `movil.html?codigo=${encodeURIComponent(valor)}`;
});

// ---------------------------------------------------------------- utilidades
function mostrar(id) { document.getElementById(id).classList.remove('d-none'); }
function ocultar(id) { document.getElementById(id).classList.add('d-none'); }

function alerta(mensaje, tipo) {
    const caja = document.getElementById('alerta');
    caja.className = `alert alert-${tipo}`;
    caja.textContent = mensaje;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function fecha(iso) {
    return iso ? new Date(iso).toLocaleString('es-EC', { dateStyle: 'short', timeStyle: 'short' }) : '';
}

function esc(texto) {
    const div = document.createElement('div');
    div.textContent = texto ?? '';
    return div.innerHTML;
}

iniciar();
