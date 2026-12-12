// assets/js/panel.js
// Revisa quien esta logueado (GET api/auth.php) y muestra las opciones segun su rol.

async function cargarUsuario() {
    const res = await fetch('api/auth.php');

    // 401 = no hay sesion: regresamos al login
    if (res.status === 401) {
        window.location.href = 'index.html';
        return;
    }

    const data = await res.json();
    const u = data.usuario;

    document.getElementById('nombreUsuario').textContent = u.nombre;
    document.getElementById('saludo').textContent = u.nombre;
    document.getElementById('rolUsuario').textContent =
        u.rol === 'admin' ? (u.cargo || 'Administrador') : 'Usuario final';

    // el rol decide que opciones se ven
    const idOpciones = u.rol === 'admin' ? 'opcionesAdmin' : 'opcionesUsuario';
    document.getElementById(idOpciones).classList.remove('d-none');
}

// cerrar sesion: DELETE api/auth.php
document.getElementById('btnSalir').addEventListener('click', async () => {
    await fetch('api/auth.php', { method: 'DELETE' });
    window.location.href = 'index.html';
});

cargarUsuario();
