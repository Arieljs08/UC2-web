// assets/js/etiquetas.js  -  Modulo B: hoja de etiquetas QR para imprimir y pegar en los equipos

async function cargarEtiquetas() {
    const res = await fetch('api/activos.php');
    if (res.status === 401) return (window.location.href = 'index.html');
    if (res.status === 403) return (window.location.href = 'panel.html');
    const data = await res.json();

    document.getElementById('etiquetas').innerHTML = data.activos.map(a => `
        <div class="col-6 col-md-3">
            <div class="etiqueta">
                <img src="api/qr.php?codigo=${encodeURIComponent(a.codigo)}" alt="QR ${a.codigo}">
                <div class="datos mt-1">
                    <strong>${a.tipo}</strong><br>
                    ${a.marca} ${a.modelo}<br>
                    <span class="text-muted">${a.ubicacion}</span><br>
                    <span class="text-muted">Soporte TI - ESPE</span>
                </div>
            </div>
        </div>`).join('');
}

cargarEtiquetas();
