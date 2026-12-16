// assets/js/activos.js  -  Modulo B: pantalla de activos (solo Administrador / Tecnico)
// Consume la API REST api/activos.php con fetch y JSON.

const API = 'api/activos.php';
const modalActivo = new bootstrap.Modal('#modalActivo');
const modalQr = new bootstrap.Modal('#modalQr');
let codigoEditando = null; // null = creando uno nuevo

// ---------------------------------------------------------------- sesion
async function verificarSesion() {
    const res = await fetch('api/auth.php');
    if (res.status === 401) return (window.location.href = 'index.html');
    const { usuario } = await res.json();
    if (usuario.rol !== 'admin') return (window.location.href = 'panel.html'); // usuario final no entra
    document.getElementById('nombreUsuario').textContent = usuario.nombre;
    cargarActivos();
}

document.getElementById('btnSalir').addEventListener('click', async () => {
    await fetch('api/auth.php', { method: 'DELETE' });
    window.location.href = 'index.html';
});

// ---------------------------------------------------------------- listar
async function cargarActivos(buscar = '') {
    const url = buscar ? `${API}?buscar=${encodeURIComponent(buscar)}` : API;
    const res = await fetch(url);
    const data = await res.json();
    if (!res.ok) return mostrarAlerta(data.mensaje, 'danger');

    const tbody = document.getElementById('tablaActivos');
    document.getElementById('totalActivos').textContent = `${data.total} activo(s)`;

    if (data.activos.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No hay activos</td></tr>';
        return;
    }

    tbody.innerHTML = data.activos.map(a => `
        <tr>
            <td class="fw-bold">${esc(a.codigo)}</td>
            <td>${esc(a.tipo)}</td>
            <td>${esc(a.marca)} <span class="text-muted">${esc(a.modelo)}</span></td>
            <td>${esc(a.ubicacion)}</td>
            <td>${etiquetaEstado(a.estado)}</td>
            <td class="text-center">${a.tickets_abiertos > 0
                ? `<span class="badge bg-warning text-dark">${a.tickets_abiertos}</span>`
                : '<span class="text-muted">0</span>'}</td>
            <td class="text-end text-nowrap">
                <button class="btn btn-sm btn-outline-success" title="Ver QR" onclick="verQr('${a.codigo}')"><i class="bi bi-qr-code"></i></button>
                <button class="btn btn-sm btn-outline-primary" title="Editar" onclick='editar(${JSON.stringify(a)})'><i class="bi bi-pencil"></i></button>
                <button class="btn btn-sm btn-outline-danger" title="Eliminar" onclick="eliminar('${a.codigo}')"><i class="bi bi-trash"></i></button>
            </td>
        </tr>`).join('');
}

function etiquetaEstado(estado) {
    const colores = { 'Operativo': 'success', 'En reparacion': 'warning text-dark', 'De baja': 'secondary' };
    const texto = estado === 'En reparacion' ? 'En reparación' : estado;
    return `<span class="badge bg-${colores[estado] || 'light text-dark'}">${esc(texto)}</span>`;
}

// buscador: espera a que el usuario deje de escribir
let pausa;
document.getElementById('buscador').addEventListener('input', e => {
    clearTimeout(pausa);
    pausa = setTimeout(() => cargarActivos(e.target.value.trim()), 300);
});

// ---------------------------------------------------------------- escaneo rapido (modulo C)
// El lector QR funciona como teclado: escribe el contenido del QR y envia Enter.
// El QR puede traer la URL completa (.../movil.html?codigo=ACT-...) o solo el codigo.
document.getElementById('formEscaneo').addEventListener('submit', e => {
    e.preventDefault();
    const leido = document.getElementById('campoEscaneo').value.trim();
    const codigo = (leido.match(/ACT-[A-Z0-9]+-\d{3}/i) || [''])[0].toUpperCase();
    if (!codigo) return mostrarAlerta('El texto escaneado no contiene un código de activo', 'danger');
    window.location.href = `movil.html?codigo=${encodeURIComponent(codigo)}`;
});

// ---------------------------------------------------------------- crear / editar
document.getElementById('btnNuevo').addEventListener('click', () => {
    codigoEditando = null;
    document.getElementById('formActivo').reset();
    document.getElementById('codigo').disabled = false;
    document.getElementById('tituloModal').textContent = 'Nuevo activo';
    document.getElementById('alertaModal').classList.add('d-none');
    modalActivo.show();
});

function editar(a) {
    codigoEditando = a.codigo;
    for (const campo of ['codigo', 'tipo', 'marca', 'modelo', 'serie', 'ubicacion', 'estado']) {
        document.getElementById(campo).value = a[campo] ?? '';
    }
    document.getElementById('codigo').disabled = true; // el codigo no se cambia: esta impreso en el QR
    document.getElementById('tituloModal').textContent = `Editar ${a.codigo}`;
    document.getElementById('alertaModal').classList.add('d-none');
    modalActivo.show();
}

document.getElementById('formActivo').addEventListener('submit', async e => {
    e.preventDefault();
    const datos = {};
    for (const campo of ['tipo', 'marca', 'modelo', 'serie', 'ubicacion', 'estado']) {
        datos[campo] = document.getElementById(campo).value.trim();
    }

    let url = API, metodo = 'POST';
    if (codigoEditando) {
        url = `${API}?codigo=${encodeURIComponent(codigoEditando)}`;
        metodo = 'PUT';
    } else {
        datos.codigo = document.getElementById('codigo').value.trim().toUpperCase();
    }

    const res = await fetch(url, {
        method: metodo,
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(datos)
    });
    const data = await res.json();

    if (!res.ok) {
        const alerta = document.getElementById('alertaModal');
        alerta.textContent = data.mensaje;
        alerta.classList.remove('d-none');
        return;
    }

    modalActivo.hide();
    mostrarAlerta(res.status === 201 ? `Activo ${data.codigo} creado` : `Activo ${data.codigo} actualizado`, 'success');
    cargarActivos(document.getElementById('buscador').value.trim());
});

// ---------------------------------------------------------------- eliminar
async function eliminar(codigo) {
    if (!confirm(`¿Eliminar el activo ${codigo}?`)) return;
    const res = await fetch(`${API}?codigo=${encodeURIComponent(codigo)}`, { method: 'DELETE' });
    const data = await res.json();
    mostrarAlerta(data.mensaje, res.ok ? 'success' : 'danger'); // 409 si tiene tickets
    if (res.ok) cargarActivos(document.getElementById('buscador').value.trim());
}

// ---------------------------------------------------------------- QR
function verQr(codigo) {
    const url = `api/qr.php?codigo=${encodeURIComponent(codigo)}`;
    document.getElementById('tituloQr').textContent = codigo;
    document.getElementById('imagenQr').src = url;
    document.getElementById('descargarQr').href = `${url}&descargar=1`;
    modalQr.show();
}

// ---------------------------------------------------------------- utilidades
function mostrarAlerta(mensaje, tipo) {
    const alerta = document.getElementById('alerta');
    alerta.className = `alert alert-${tipo}`;
    alerta.textContent = mensaje;
    setTimeout(() => alerta.classList.add('d-none'), 4000);
}

// evita que un texto con < > se interprete como HTML
function esc(texto) {
    const div = document.createElement('div');
    div.textContent = texto ?? '';
    return div.innerHTML;
}

verificarSesion();
