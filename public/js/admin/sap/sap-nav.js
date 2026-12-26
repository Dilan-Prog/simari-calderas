/*
 * Header único y navegación del panel (sin menú lateral). Diseño: «1 · Header y navegación».
 *
 *  - Buscador compacto (Ctrl/⌘ K): vacío → Recientes y Favoritos; al escribir → resultados planos con
 *    la ruta y la coincidencia resaltada. Busca solo secciones, módulos y acciones (no registros) e
 *    ignora acentos.
 *  - Directorios: modo Árbol (por defecto, una columna de 300 px + resumen de 340 px) o Columnas
 *    (casi a pantalla completa). Íconos o Carpetas. Todo según las preferencias del usuario.
 *  - Celular: buscador y Directorios a pantalla completa (Árbol = acordeones; Columnas = un nivel
 *    por pantalla con Atrás y migas).
 *  - Sin header (ajuste ui.sap_nav apagado): window.SAP_NAV.open() abre el buscador flotante y pide el
 *    árbol a /admin/nav/arbol.
 *
 * API: window.SAP_NAV = { open(), openExplorer(), close() }.
 * Contrato: side-session-notes/contratos-fase6-navegacion.md (sección A).
 */
(function () {
    'use strict';
    if (window.SAP_NAV) return;

    /* ───────────── íconos (trazos estilo Lucide) ───────────── */
    var P = {
        cart: 'M8 21a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM19 21a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12',
        trend: 'M22 7l-8.5 8.5-5-5L2 17M16 7h6v6',
        clip: 'M9 2h6a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1ZM16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2M12 11h4M12 16h4M8 11h.01M8 16h.01',
        wrench: 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z',
        truck: 'M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14M17 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
        wallet: 'M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4',
        box: 'M16.5 9.4 7.55 4.24M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16ZM3.29 7 12 12l8.71-5M12 22V12',
        shield: 'M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1ZM9 12l2 2 4-4',
        chart: 'M3 3v18h18M18 17V9M13 17V5M8 17v-3',
        grid: 'M3 3h7v7H3ZM14 3h7v7h-7ZM14 14h7v7h-7ZM3 14h7v7H3Z',
        folder: 'M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z',
        folderOpen: 'm6 14 1.5-2.9A2 2 0 0 1 9.24 10H20a2 2 0 0 1 1.94 2.5l-1.54 6a2 2 0 0 1-1.95 1.5H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.9a2 2 0 0 1 1.69.9l.81 1.2a2 2 0 0 0 1.67.9H18a2 2 0 0 1 2 2v2',
        file: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4',
        filetext: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        eye: 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        plus: 'M5 12h14M12 5v14',
        pencil: 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2M10 11v6M14 11v6',
        imgplus: 'M16 5h6M19 2v6M21 11.5V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7.5M21 15l-3.086-3.086a2 2 0 0 0-2.828 0L6 21M9 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
        image: 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM21 15l-3.086-3.086a2 2 0 0 0-2.828 0L6 21',
        settings: 'M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        sortud: 'm21 16-4 4-4-4M17 20V4M3 8l4-4 4 4M7 4v16',
        filepen: 'M12.5 22H18a2 2 0 0 0 2-2V7l-5-5H6a2 2 0 0 0-2 2v9.5M14 2v4a2 2 0 0 0 2 2h4M13.38 12.62a1 1 0 0 1 3 3l-5.01 5.02a2 2 0 0 1-.86.51l-2.87.84a.5.5 0 0 1-.62-.62l.84-2.87a2 2 0 0 1 .51-.86z',
        hand: 'M18 11V6a2 2 0 0 0-4 0M14 10V4a2 2 0 0 0-4 0v2M10 10.5V6a2 2 0 0 0-4 0v8M18 8a2 2 0 1 1 4 0v6a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15',
        copy: 'M10 8h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H10a2 2 0 0 1-2-2V10a2 2 0 0 1 2-2ZM4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2',
        printer: 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        down: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3',
        up: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12',
        sliders: 'M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4',
        user: 'M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
        users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
        message: 'M7.9 20A9 9 0 1 0 4 16.1L2 22Z',
        megaphone: 'm3 11 18-5v12L3 14v-3zM11.6 16.8a3 3 0 1 1-5.8-1.6',
        mail: 'M22 6l-10 7L2 6M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
        inbox: 'M22 12h-6l-2 3h-4l-2-3H2M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11Z',
        calendar: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
        factory: 'M2 20a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8l-7 5V8l-7 5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2ZM17 18h1M12 18h1M7 18h1',
        warehouse: 'M22 8.35V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8.35A2 2 0 0 1 3.26 6.5l8-3.2a2 2 0 0 1 1.48 0l8 3.2A2 2 0 0 1 22 8.35ZM6 18h12M6 14h12M6 10h12',
        briefcase: 'M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16M4 6h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2Z',
        dollar: 'M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
        tag: 'M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42zM7.5 8a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1Z',
        home: 'm3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM9 22V12h6v10',
        globe: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10Z',
        clock: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
        star: 'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2Z',
        search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3',
        list: 'M3 12h.01M3 18h.01M3 6h.01M8 12h13M8 18h13M8 6h13',
        card: 'M2 10h20M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Z',
        pin: 'M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0ZM12 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
        target: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 18a6 6 0 1 0 0-12 6 6 0 0 0 0 12ZM12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
        layers: 'm12 2 10 5-10 5L2 7zM2 17l10 5 10-5M2 12l10 5 10-5',
        activity: 'M22 12h-4l-3 9L9 3l-3 9H2',
        zap: 'M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z',
        database: 'M12 8c4.97 0 9-1.34 9-3s-4.03-3-9-3-9 1.34-9 3 4.03 3 9 3ZM3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5M3 12c0 1.66 4 3 9 3s9-1.34 9-3',
        receipt: 'M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1ZM16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8M12 17.5v-11',
        droplet: 'M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z',
        phone: 'M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z',
        link: 'M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71',
        menu: 'M4 6h16M4 12h16M4 18h16',
        refresh: 'M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8M21 3v5h-5M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16M8 16H3v5',
        chevR: 'm9 18 6-6-6-6', chevD: 'm6 9 6 6 6-6', back: 'm12 19-7-7 7-7M19 12H5', x: 'M18 6 6 18M6 6l12 12'
    };
    /* Nombre Lucide (o parecido) → trazo. Lo que no se reconoce cae en una palabra clave o en el genérico. */
    var ALIAS = {
        'shopping-cart': 'cart', 'shopping-bag': 'cart', store: 'cart', 'trending-up': 'trend', 'chart-line': 'trend', handshake: 'trend',
        'clipboard-list': 'clip', clipboard: 'clip', 'clipboard-check': 'clip', hammer: 'wrench', tool: 'wrench', 'hard-hat': 'wrench',
        package: 'box', boxes: 'box', 'package-check': 'box', 'shield-check': 'shield', lock: 'shield', 'bar-chart': 'chart',
        'bar-chart-2': 'chart', 'bar-chart-3': 'chart', 'chart-bar': 'chart', 'chart-column': 'chart', 'pie-chart': 'chart', 'chart-pie': 'chart',
        'layout-grid': 'grid', 'layout-dashboard': 'grid', layout: 'grid', 'folder-open': 'folderOpen', 'file-text': 'filetext',
        files: 'file', edit: 'pencil', 'square-pen': 'pencil', pen: 'pencil', 'trash-2': 'trash', 'image-plus': 'imgplus', images: 'image',
        cog: 'settings', 'settings-2': 'settings', 'arrow-up-down': 'sortud', 'arrow-down-up': 'sortud', 'file-pen': 'filepen', 'file-edit': 'filepen',
        'hand-grab': 'hand', duplicate: 'copy', download: 'down', upload: 'up', 'sliders-horizontal': 'sliders', 'user-round': 'user',
        'user-plus': 'user', 'users-round': 'users', contact: 'users', 'message-circle': 'message', 'message-square': 'message',
        'messages-square': 'message', whatsapp: 'message', chat: 'message', 'mail-open': 'mail', send: 'mail', 'calendar-days': 'calendar',
        'calendar-check': 'calendar', 'dollar-sign': 'dollar', 'circle-dollar-sign': 'dollar', banknote: 'dollar', coins: 'dollar',
        tags: 'tag', house: 'home', 'map-pin': 'pin', map: 'pin', 'credit-card': 'card', 'list-checks': 'list', 'list-todo': 'list',
        'check-square': 'list', 'file-spreadsheet': 'filetext', newspaper: 'filetext', 'book-open': 'filetext', 'scroll-text': 'filetext',
        'calculator': 'grid', 'git-branch': 'layers', workflow: 'layers', 'refresh-cw': 'refresh', 'rotate-ccw': 'refresh',
        'bell': 'message', 'monitor': 'activity', 'gauge': 'activity', 'flask-conical': 'droplet', 'waves': 'droplet', 'link-2': 'link'
    };
    var KEYWORDS = [['cart', 'cart'], ['shop', 'cart'], ['trend', 'trend'], ['chart', 'chart'], ['clip', 'clip'], ['wrench', 'wrench'], ['truck', 'truck'],
        ['wallet', 'wallet'], ['box', 'box'], ['pack', 'box'], ['shield', 'shield'], ['folder', 'folder'], ['file', 'file'], ['user', 'users'],
        ['mail', 'mail'], ['message', 'message'], ['calendar', 'calendar'], ['factory', 'factory'], ['ware', 'warehouse'], ['dollar', 'dollar'],
        ['tag', 'tag'], ['image', 'image'], ['setting', 'settings'], ['star', 'star'], ['list', 'list']];
    var ACT_ICON = {
        'vista general': 'eye', 'visualizacion': 'eye', 'visualización': 'eye', 'ver': 'eye', 'crear': 'plus', 'nuevo': 'plus', 'nueva': 'plus', 'agregar': 'plus', 'editar': 'pencil',
        'editar plantilla': 'filepen', 'eliminar': 'trash', 'exportar': 'down', 'importar': 'up', 'configuracion': 'settings',
        'subir imagenes': 'imgplus', 'reordenar': 'sortud', 'tomar lead': 'hand', 'copiar': 'copy', 'duplicar': 'copy', 'imprimir': 'printer'
    };
    function iconPath(name, fallback) {
        if (name) {
            var n = String(name).toLowerCase().replace(/^lucide-|^icon-/, '');
            if (P[n]) return P[n];
            if (ALIAS[n]) return P[ALIAS[n]];
            for (var i = 0; i < KEYWORDS.length; i++) if (n.indexOf(KEYWORDS[i][0]) >= 0) return P[KEYWORDS[i][1]];
        }
        return P[fallback] || P.file;
    }
    function svg(d, size, fill) {
        size = size || 14;
        return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="' + (fill || 'none') + '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg>';
    }
    function starSvg(on, size) { return svg(P.star, size || 12, on ? 'currentColor' : 'none'); }

    /* ───────────── utilidades ───────────── */
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    /* Normaliza carácter por carácter (misma longitud): así el índice sirve para resaltar el texto original. */
    function norm(s) { var o = ''; s = String(s == null ? '' : s); for (var i = 0; i < s.length; i++) { o += s[i].normalize('NFD')[0].toLowerCase(); } return o; }
    function slug(s) { return norm(s).replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); }
    function hl(text, toks) {
        var n = norm(text), at = -1, len = 0;
        for (var i = 0; i < toks.length; i++) { var x = n.indexOf(toks[i]); if (x >= 0) { at = x; len = toks[i].length; break; } }
        if (at < 0) return esc(text);
        return esc(text.slice(0, at)) + '<mark>' + esc(text.slice(at, at + len)) + '</mark>' + esc(text.slice(at + len));
    }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }
    function post(url, body, method) {
        if (!url) return Promise.resolve(null);
        return fetch(url, {
            method: method || 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body || {})
        }).then(function (r) { return r.ok ? r.json().catch(function () { return {}; }) : Promise.reject(r); });
    }
    function getJson(url) {
        return fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(r); });
    }
    function parseJson(id) { var el = document.getElementById(id); if (!el) return null; try { return JSON.parse(el.textContent || 'null'); } catch (e) { return null; } }
    function isMobile() { return window.matchMedia && window.matchMedia('(max-width: 767px)').matches; }
    function isMac() { return /Mac|iPhone|iPad/.test(navigator.platform || ''); }

    /* ───────────── estado ───────────── */
    var header = document.getElementById('sapNav');
    var cfg = parseJson('sapNavConfig') || {};
    var data = parseJson('sapNavData');
    var loaded = !!data;
    var S = {
        prefs: { iconStyle: 'carpetas', navMode: 'arbol', position: 'inicio' },
        favs: [], recents: [], nodes: {}, roots: [], order: [],
        menu: false, menuIdx: 0, menuRows: [],
        dirs: false, exp: {}, tsel: null,
        csec: null, cmod: null, csub: null, cfocus: 0, cidx: { 0: 0, 1: 0, 2: 0, 3: 0 },
        sum: {}, sheet: null, mstack: []
    };
    var role = header ? header.getAttribute('data-role') || '' : '';

    function setData(d) {
        d = d || {};
        S.prefs = Object.assign({ iconStyle: 'carpetas', navMode: 'arbol', position: 'inicio' }, d.prefs || {});
        S.favs = (d.favorites || []).slice();
        S.recents = (d.recents || []).slice();
        S.nodes = {}; S.roots = []; S.order = [];
        (d.sections || []).forEach(function (s) {
            var sec = addNode(s, 'sec', null);
            (s.modules || []).forEach(function (m) { addMod(m, sec, 'mod'); });
        });
        if (header) {
            header.setAttribute('data-pos', S.prefs.position);
            header.setAttribute('data-mode', S.prefs.navMode);
            header.setAttribute('data-icons', S.prefs.iconStyle);
        }
    }
    function addMod(m, parent, kind) {
        var n = addNode(m, kind, parent);
        (m.actions || []).forEach(function (a) { addNode(a, 'act', n); });
        (m.children || m.submodules || []).forEach(function (c) { addMod(c, n, 'sub'); });
        if (!n.url) { var first = n.kids.filter(function (k) { return k.kind === 'act' && k.url; })[0]; if (first) n.url = first.url; }
    }
    function addNode(src, kind, parent) {
        var label = src.label || src.name || '';
        var key = src.key || ((parent ? parent.key + '.' : '') + slug(label));
        var n = {
            key: key, label: label, kind: kind, url: src.url || null, icon: src.icon || null, danger: !!src.danger,
            summary: src.summary || '', status: src.status || null, parent: parent, kids: [], path: (parent ? parent.path : []).concat([label])
        };
        if (!n.danger && kind === 'act' && /^eliminar/.test(norm(label))) n.danger = true;
        if (parent) parent.kids.push(n); else S.roots.push(n);
        S.nodes[key] = n; S.order.push(n);
        return n;
    }
    function isFav(key) { return S.favs.indexOf(key) >= 0; }
    /* Módulo sin pantalla SAP aprobada: etiqueta «Pendiente de maquetación» junto al nombre. */
    function pendTag(n) { return n && n.status === 'pendiente' ? '<span class="sapnav-pend" title="Pendiente de maquetación: sin pantalla SAP aprobada todavía">Pendiente</span>' : ''; }
    function folders() { return S.prefs.iconStyle === 'carpetas'; }
    function nodeIcon(n, open) {
        if (n.kind === 'act') return iconPath(n.icon, ACT_ICON[norm(n.label)] || 'file');
        if (folders()) return open ? P.folderOpen : P.folder;
        return iconPath(n.icon, n.kind === 'sec' ? 'grid' : 'file');
    }
    var KIND = { sec: 'Sección', mod: 'Módulo', sub: 'Submódulo', act: 'Acción' };

    function ensureData() {
        if (loaded) return Promise.resolve();
        if (!cfg.tree) { loaded = true; setData({}); return Promise.resolve(); }
        return getJson(cfg.tree).then(function (d) { loaded = true; setData(d); }).catch(function () { loaded = true; setData({}); });
    }
    /* Refresca favoritos/recientes (otra pestaña pudo cambiarlos) sin bloquear. */
    var refreshed = false;
    function softRefresh() {
        if (refreshed || !cfg.tree || !data) return; refreshed = true;
        getJson(cfg.tree).then(function (d) {
            if (!d) return;
            S.favs = (d.favorites || S.favs).slice(); S.recents = (d.recents || S.recents).slice();
            if (S.menu) renderMenu(); if (S.dirs) renderDirs();
        }).catch(function () {});
    }

    /* ───────────── navegación, favoritos y recientes ───────────── */
    function go(n) {
        if (!n) return;
        if (n.kind === 'sec') { openExplorer(n.key); return; }
        if (!n.url) return;
        post(cfg.recent, { key: n.key }).catch(function () {});
        closeAll();
        openUrl(n.key, n.url, n.label);
    }
    /* La Bandeja de leads (Inbox de entrada, Inbox de correo y Respuestas rápidas, con sus acciones) se abre siempre en
       ventana, también desde un listado: se contesta un lead sin perder la pantalla en la que se estaba.
       Desde Inicio (lienzo vacío) no hay nada que conservar: ahí todo abre a pantalla completa. */
    var ALWAYS_WINDOW = /(^|\.)leads-inbox(\.|$)/;
    function onEmptyHome() { return !!document.querySelector('main.sapnav-home:not(.sap-pick)'); }
    function openUrl(key, url, label) {
        if (window.self !== window.top || onEmptyHome() || !(inDocument() || ALWAYS_WINDOW.test(key || ''))) { leaveTo(url); return; }
        withDialog(function (ok) { if (ok) openInModal(url, label); else leaveTo(url); });
    }
    /* Las pantallas clásicas no cargan la capa SAP: se trae al abrir la primera ventana. Si no carga, se navega normal. */
    function withDialog(cb) {
        if (window.SAP && SAP.dialog) { cb(true); return; }
        var me = document.querySelector('script[data-sap-shell]');
        if (!me) { cb(false); return; }
        var css = document.createElement('link'); css.rel = 'stylesheet'; css.href = me.getAttribute('data-sap-css');
        var js = document.createElement('script'); js.src = me.getAttribute('data-sap-shell');
        var left = 2, step = function () { if (--left === 0) cb(!!(window.SAP && SAP.dialog)); };
        css.onload = css.onerror = js.onload = js.onerror = step;
        document.head.appendChild(css); document.head.appendChild(js);
    }
    /* Dentro de un documento (crear / editar / ver, p. ej. una cotización) Directorios abre la pantalla elegida en un
       modal grande encima, sin salir ni perder lo capturado. Desde una lista navega, salvo ALWAYS_WINDOW. */
    function inDocument() {
        var p = document.querySelector('[data-sap-page][data-sap-mode]');
        return !!p && window.self === window.top;
    }
    function openInModal(url, label) {
        var u;
        try { u = new URL(url, location.href); } catch (e) { leaveTo(url); return; }
        if (u.origin !== location.origin) { leaveTo(url); return; }
        u.searchParams.set('embed', '1');
        var wrap = document.createElement('div');
        wrap.className = 'sapnav-modal__wrap';
        wrap.innerHTML = '<div class="sapnav-modal__load">Cargando…</div>';
        var fr = document.createElement('iframe');
        fr.className = 'sapnav-modal__frame';
        fr.setAttribute('data-sap-embed-frame', '1');
        fr.title = label || 'Directorios';
        fr.src = u.toString();
        var dlg;
        fr.addEventListener('load', function () {
            var l = wrap.querySelector('.sapnav-modal__load'); if (l) l.remove();
            // El título del modal sigue a la pantalla abierta (p. ej. «Clientes · Vista general»), también si navegas dentro.
            try { var t = fr.contentDocument.title, h = dlg && dlg.el && dlg.el.querySelector('.sap-dialog__title'); if (t && h) h.textContent = t; } catch (e) {}
            tourButton(fr, dlg);
        });
        wrap.appendChild(fr);
        // Con algo escrito sin guardar dentro de la ventana, cerrar pregunta primero.
        function mayClose() {
            var inner; try { inner = fr.contentWindow.SAP; } catch (e) { return true; }
            if (!inner || !inner.dirty || !inner.dirty.get || !inner.dirty.get()) return true;
            return SAP.confirmLeave({}).then(function (ok) { if (ok) inner.dirty.set(false); return ok; });
        }
        dlg = SAP.dialog.open({
            title: label || 'Directorios', hint: inDocument() ? 'Se abre encima del documento: lo que llevas capturado no se pierde · Esc cierra' : 'Se abre encima de la pantalla en la que estás · Esc cierra',
            content: wrap, className: 'sapnav-modal', layer: 'dialog', beforeClose: mayClose,
            buttons: [
                { label: 'Abrir en pantalla completa', onClick: function () {
                    var cur; try { cur = new URL(fr.contentWindow.location.href); cur.searchParams.delete('embed'); cur = cur.toString(); } catch (e) { cur = url; }
                    return Promise.resolve(mayClose()).then(function (ok) { if (ok) { dlg.close(); leaveTo(cur); } return ok; });
                } },
                { label: 'Cerrar', primary: true, onClick: mayClose }
            ]
        });
    }
    /* Recorrido de la pantalla abierta en la ventana: botón en el título, solo si esa pantalla tiene recorrido (sap-tour.js). */
    function tourButton(fr, dlg) {
        var hint = dlg && dlg.el && dlg.el.querySelector('.sap-dialog__hint'), tour = null;
        if (!hint) return;
        try { tour = fr.contentWindow.SAP && fr.contentWindow.SAP.tour; } catch (e) {}
        var b = dlg.el.querySelector('.sapnav-modal__tour');
        if (!tour) { if (b) b.remove(); return; }
        if (b) return;
        b = document.createElement('button');
        b.type = 'button'; b.className = 'sapnav-modal__tour'; b.title = 'Recorrido: te explica esta pantalla paso a paso';
        b.innerHTML = svg('M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM16.24 7.76l-2.12 6.36-6.36 2.12 2.12-6.36z', 16) + '<span>Recorrido</span>';
        b.addEventListener('click', function () { try { fr.contentWindow.focus(); fr.contentWindow.SAP.tour.open(); } catch (e) {} });
        hint.parentNode.insertBefore(b, hint);
    }
    function goRecent(r) {
        var n = S.nodes[r.key];
        if (n) { go(n); return; }
        if (r.url) { closeAll(); openUrl(r.key, r.url, r.label); }
    }
    /** Con cambios sin guardar en una pantalla SAP, pregunta con el modal de la app (SAP.navigate), no con el del navegador. */
    function leaveTo(url) {
        if (window.SAP && typeof window.SAP.navigate === 'function') window.SAP.navigate(url);
        else window.location.href = url;
    }
    function toggleFav(key) {
        var on = !isFav(key);
        S.favs = on ? S.favs.concat([key]) : S.favs.filter(function (k) { return k !== key; });
        rerender();
        post(cfg.favorite, { key: key }).then(function (d) {
            if (d && typeof d.fav === 'boolean' && d.fav !== on) {
                S.favs = d.fav ? S.favs.concat([key]) : S.favs.filter(function (k) { return k !== key; });
                rerender();
            }
        }).catch(function () {
            S.favs = on ? S.favs.filter(function (k) { return k !== key; }) : S.favs.concat([key]);
            rerender();
            if (window.eqToast) window.eqToast({ type: 'err', title: 'No se pudo cambiar el favorito', body: 'Inténtalo de nuevo.', seconds: 5 });
        });
    }
    function rerender() { if (S.menu) renderMenu(); if (S.dirs) renderDirs(); if (S.sheet) renderSheet(); }

    /* ───────────── búsqueda ───────────── */
    function tokens(q) { return norm(q).split(/\s+/).filter(Boolean); }
    function search(q) {
        var toks = tokens(q); if (!toks.length) return [];
        var out = [];
        S.order.forEach(function (n) {
            var hay = norm(n.path.join(' '));
            for (var i = 0; i < toks.length; i++) if (hay.indexOf(toks[i]) < 0) return;
            var ln = norm(n.label), first = toks[toks.length - 1];
            var score = ln.indexOf(first) === 0 ? 0 : (ln.indexOf(first) >= 0 ? 1 : 3);
            score += { mod: 0, sub: 0.2, act: 0.4, sec: 0.6 }[n.kind] || 0;
            out.push({ n: n, s: score + n.path.length * 0.01 });
        });
        out.sort(function (a, b) { return a.s - b.s; });
        return out.slice(0, 40).map(function (x) { return x.n; });
    }

    /* ───────────── menú compacto ───────────── */
    var input = header ? header.querySelector('[data-sapnav-input]') : null;
    var menuEl = header ? header.querySelector('#sapNavMenu') : null;
    var dirsBtn = header ? header.querySelector('[data-sapnav-dirs]') : null;
    var panelEl = header ? header.querySelector('[data-sapnav-panel]') : null;
    var scrim = null;

    function menuRowsFor(q) {
        var groups = [];
        if (!tokens(q).length) {
            var favs = S.favs.map(function (k) { return S.nodes[k]; }).filter(Boolean).slice(0, 6);
            var recs = S.recents.slice(0, 4);
            if (recs.length) groups.push({ t: 'Recientes', rows: recs.map(function (r) { return { rec: r, n: S.nodes[r.key] || null }; }) });
            if (favs.length) groups.push({ t: 'Favoritos', rows: favs.map(function (n) { return { n: n, fav: true }; }) });
        } else {
            var res = search(q);
            if (res.length) groups.push({ t: 'Resultados', rows: res.map(function (n) { return { n: n }; }) });
        }
        return groups;
    }
    function rowHtml(r, i, toks, active) {
        var n = r.n, parts, icon, kind;
        if (n) { parts = n.path; icon = nodeIcon(n, false); kind = KIND[n.kind]; }
        else { parts = String(r.rec.path || r.rec.label || '').split(' › '); icon = P.clock; kind = 'Reciente'; }
        var path = parts.map(function (p, j) {
            var last = j === parts.length - 1;
            return (j ? '<span class="sapnav-m__sep" aria-hidden="true">›</span>' : '') +
                '<span class="sapnav-m__part' + (last ? ' is-last' : '') + (last && n && n.danger ? ' is-danger' : '') + '">' + hl(p, toks) + '</span>';
        }).join('');
        return '<button type="button" class="sapnav-m__row' + (active ? ' is-active' : '') + '" role="option" id="sapnav-opt-' + i + '" aria-selected="' + (active ? 'true' : 'false') + '" data-i="' + i + '">' +
            '<span class="sapnav-m__ico' + (r.fav ? ' is-fav' : '') + '">' + svg(r.fav ? P.star : icon, 15, r.fav ? 'currentColor' : null) + '</span>' +
            '<span class="sapnav-m__path">' + path + '</span>' +
            '<span class="sapnav-m__kind">' + esc(kind) + '</span>' +
            '<span class="sapnav-m__enter">' + (active ? '<span>Enter ↵</span>' : '') + '</span></button>';
    }
    function menuListHtml(q) {
        var groups = menuRowsFor(q), toks = tokens(q), flat = [], html = '';
        groups.forEach(function (g) {
            html += '<div class="sapnav-m__group" role="presentation">' + esc(g.t) + '</div>';
            g.rows.forEach(function (r) { html += rowHtml(r, flat.length, toks, flat.length === S.menuIdx); flat.push(r); });
        });
        if (!flat.length) {
            html += toks.length
                ? '<div class="sapnav-m__empty"><b>Sin resultados</b><span>Busca secciones, módulos o acciones (no registros). Solo ves lo que tu rol permite.</span></div>'
                : '<div class="sapnav-m__empty"><b>Aún no tienes recientes ni favoritos</b><span>Escribe para buscar, o marca un módulo con la estrella en Directorios.</span></div>';
        }
        S.menuRows = flat;
        var count = toks.length ? (flat.length === 1 ? '1 resultado' : flat.length + ' resultados') : 'Recientes y favoritos';
        return { list: html, count: count };
    }
    function renderMenu() {
        if (!menuEl) return;
        var q = input ? input.value : '';
        if (S.menuIdx >= 0 && S.menuRows.length && S.menuIdx >= S.menuRows.length) S.menuIdx = 0;
        var m = menuListHtml(q);
        menuEl.innerHTML = '<div class="sapnav-m__list">' + m.list + '</div>' +
            '<div class="sapnav-m__foot"><span>' + esc(m.count) + '</span><span><b>↑ ↓</b> moverse · <b>Enter</b> abrir · <b>Esc</b> cerrar</span>' +
            '<button type="button" class="sapnav-m__dirs" data-sapnav-todirs>Ver en Directorios</button></div>';
        if (input) input.setAttribute('aria-activedescendant', S.menuRows.length ? 'sapnav-opt-' + S.menuIdx : '');
        var act = menuEl.querySelector('.sapnav-m__row.is-active'); if (act && act.scrollIntoView) act.scrollIntoView({ block: 'nearest' });
    }
    function openMenu() {
        if (!menuEl) return;
        closeDirs(); closeProfile();
        ensureData().then(function () {
            S.menu = true; S.menuIdx = 0; menuEl.hidden = false;
            header.classList.add('is-menu'); if (input) input.setAttribute('aria-expanded', 'true');
            renderMenu(); softRefresh();
        });
    }
    function closeMenu() {
        if (!S.menu) return;
        S.menu = false; if (menuEl) { menuEl.hidden = true; menuEl.innerHTML = ''; }
        if (header) header.classList.remove('is-menu'); if (input) input.setAttribute('aria-expanded', 'false');
    }
    function activateMenuRow(i) {
        var r = S.menuRows[i]; if (!r) return;
        if (r.n) go(r.n); else goRecent(r.rec);
    }

    /* ───────────── Directorios: modo Árbol ───────────── */
    function treeRows() {
        var toks = S.dirs && input ? tokens(input.value) : [];
        var rows = [];
        var match = function (n) {
            var ln = norm(n.label), hay = norm(n.path.join(' '));
            var inLabel = false;
            for (var i = 0; i < toks.length; i++) { if (hay.indexOf(toks[i]) < 0) return false; if (ln.indexOf(toks[i]) >= 0) inLabel = true; }
            return inLabel;
        };
        var keep = {}, auto = {}, matches = 0;
        if (toks.length) {
            var mark = function (n) {
                var any = false;
                n.kids.forEach(function (k) { if (mark(k)) any = true; });
                var self = match(n); if (self) matches++;
                if (any) auto[n.key] = true;
                if (self || any) keep[n.key] = true;
                return self || any;
            };
            S.roots.forEach(mark);
        }
        var walk = function (n, level) {
            if (toks.length && !keep[n.key]) return;
            var hasKids = n.kids.length > 0;
            var open = hasKids && (toks.length ? !!auto[n.key] : !!S.exp[n.key]);
            rows.push({ n: n, level: level, open: open, hasKids: hasKids });
            if (open) n.kids.forEach(function (k) { walk(k, level + 1); });
        };
        if (!toks.length) {
            var favs = S.favs.map(function (k) { return S.nodes[k]; }).filter(Boolean);
            var recs = S.recents.filter(function (r) { return S.nodes[r.key]; }).slice(0, 5);
            [['#fav', 'Favoritos', P.star, favs], ['#rec', 'Recientes', P.clock, recs.map(function (r) { return S.nodes[r.key]; })]].forEach(function (g) {
                if (!g[3].length) return;
                var open = grpOpen(g[0]);
                rows.push({ grp: true, key: g[0], label: g[1], icon: g[2], count: g[3].length, level: 0, open: open, hasKids: true });
                if (open) g[3].forEach(function (n) { rows.push({ link: true, n: n, key: g[0] + ':' + n.key, level: 1, open: false, hasKids: false }); });
            });
        }
        S.roots.forEach(function (n) { walk(n, 0); });
        return { rows: rows, toks: toks, matches: matches };
    }
    function rowKey(r) { return r.grp || r.link ? r.key : r.n.key; }
    function treeRowHtml(r, toks) {
        var key = rowKey(r), sel = key === S.tsel, n = r.n;
        var kind = r.grp ? 'grp' : (r.link ? 'act' : n.kind);
        var label = r.grp ? r.label : (r.link ? n.path.slice(-2).join(' › ') : n.label);
        var icon = r.grp ? r.icon : (r.link ? nodeIcon(n, false) : nodeIcon(n, r.open || sel));
        var folder = !r.grp && !r.link && folders() && n.kind !== 'act';
        var starable = !r.grp && (r.link || n.kind === 'mod' || n.kind === 'sub' || n.kind === 'act');
        var fav = starable && isFav(n.key);
        var badge = r.grp ? r.count : (!r.link && (n.kind === 'sec' || (n.kind === 'mod' && !r.open)) ? n.kids.length : null);
        var cls = 'sapnav-r sapnav-r--' + kind + (sel ? ' is-sel' : '') + (n && n.danger && !r.link ? ' is-danger' : '') + (folder ? ' is-folder' : '') + (r.grp && key === '#fav' ? ' is-favgrp' : '');
        return '<div class="' + cls + '" role="treeitem" id="sapnav-t-' + esc(slug(key)) + '" aria-level="' + (r.level + 1) + '" aria-selected="' + (sel ? 'true' : 'false') + '"' +
            (r.hasKids ? ' aria-expanded="' + (r.open ? 'true' : 'false') + '"' : '') + ' data-key="' + esc(key) + '" style="padding-left:' + (r.level * 14) + 'px">' +
            (r.hasKids
                ? '<button type="button" class="sapnav-r__chev" tabindex="-1" data-toggle="' + esc(key) + '" aria-label="' + (r.open ? 'Contraer ' : 'Expandir ') + esc(label) + '">' + svg(r.open ? P.chevD : P.chevR, 12) + '</button>'
                : '<span class="sapnav-r__pad"></span>') +
            '<button type="button" class="sapnav-r__btn" tabindex="-1" data-pick="' + esc(key) + '"' + (r.link ? ' title="' + esc(n.path.join(' › ')) + '"' : '') + '>' +
            '<span class="sapnav-r__ico">' + svg(icon, 14, r.grp && key === '#fav' ? 'currentColor' : null) + '</span>' +
            '<span class="sapnav-r__label">' + (r.grp ? esc(label) : hl(label, toks)) + '</span>' + (!r.grp && !r.link ? pendTag(n) : '') +
            (badge != null ? '<span class="sapnav-r__badge">' + badge + '</span>' : '') + '</button>' +
            (starable
                ? '<button type="button" class="sapnav-star' + (fav ? ' on' : '') + '" tabindex="-1" data-star="' + esc(n.key) + '" aria-pressed="' + (fav ? 'true' : 'false') + '" aria-label="' + (fav ? 'Quitar de favoritos' : 'Agregar a favoritos') + '" title="' + (fav ? 'Quitar de favoritos' : 'Agregar a favoritos') + '">' + starSvg(fav) + '</button>'
                : '<span class="sapnav-star__pad"></span>') +
            '</div>';
    }
    function selectedModule() {
        var k = S.tsel; if (!k) return null;
        if (k.indexOf(':') > 0 && k.charAt(0) === '#') k = k.split(':').slice(1).join(':');
        var n = S.nodes[k]; if (!n) return null;
        while (n && n.kind === 'act') n = n.parent;
        return n && (n.kind === 'mod' || n.kind === 'sub') ? n : null;
    }
    function treeHtml(forSheet) {
        var t = treeRows(), html = '';
        if (S.tsel && !t.rows.some(function (r) { return rowKey(r) === S.tsel; })) S.tsel = null;
        // Al filtrar, queda elegida la primera coincidencia (Enter la abre).
        if (!S.tsel && t.toks.length) {
            var hit = t.rows.filter(function (r) { return r.n && norm(r.n.label).indexOf(t.toks[t.toks.length - 1]) >= 0; });
            var best = hit.filter(function (r) { return r.n.kind !== 'sec'; })[0] || hit[0];
            if (best) S.tsel = rowKey(best);
        }
        t.rows.forEach(function (r) { html += treeRowHtml(r, t.toks); });
        if (!t.rows.length) html = '<div class="sapnav-t__empty">Sin resultados. Busca secciones, módulos o acciones (no registros).</div>';
        var count = t.toks.length ? (t.matches === 1 ? '1 coincidencia' : t.matches + ' coincidencias') : t.rows.length + ' visibles';
        var mod = null; // Sin panel de resumen a la derecha: solo el árbol.
        return '<div class="sapnav-t' + (mod ? ' has-sum' : '') + '">' +
            (forSheet ? '' : '<div class="sapnav-t__head"><span class="sapnav-t__title">' + (t.toks.length ? 'RESULTADOS EN EL ÁRBOL' : 'DIRECTORIOS') + '</span><span class="sapnav-t__count">' + esc(count) + '</span></div>') +
            '<div class="sapnav-t__tree" role="tree" aria-label="Árbol de navegación" tabindex="0" data-sapnav-tree' + (S.tsel ? ' aria-activedescendant="sapnav-t-' + esc(slug(S.tsel)) + '"' : '') + '>' + html + '</div>' +
            (forSheet ? '' : '<div class="sapnav-t__foot">↑↓ mover · → abrir · ← cerrar · Enter ir · Esc salir</div>') +
            '</div>' + (mod ? summaryHtml(mod, false) : '');
    }
    function treeVisible() { return treeRows().rows; }
    function treeMove(delta) {
        var rows = treeVisible(); if (!rows.length) return;
        var i = rows.findIndex(function (r) { return rowKey(r) === S.tsel; });
        i = i < 0 ? (delta > 0 ? 0 : rows.length - 1) : Math.max(0, Math.min(rows.length - 1, i + delta));
        S.tsel = rowKey(rows[i]); renderDirs(); scrollSel();
    }
    // Favoritos abre por defecto; Recientes queda cerrado hasta que el usuario lo despliega.
    function grpOpen(key) { return key === '#rec' ? S.exp[key] === true : S.exp[key] !== false; }
    function treeToggle(key, force) {
        var open = key.charAt(0) === '#' ? grpOpen(key) : !!S.exp[key];
        var next = typeof force === 'boolean' ? force : !open;
        S.exp[key] = next;
    }
    function treeRight() {
        var rows = treeVisible(), r = rows.find(function (x) { return rowKey(x) === S.tsel; }); if (!r) { treeMove(1); return; }
        if (r.hasKids && !r.open) { treeToggle(rowKey(r), true); renderDirs(); }
        else if (r.hasKids) treeMove(1);
    }
    function treeLeft() {
        var rows = treeVisible(), i = rows.findIndex(function (x) { return rowKey(x) === S.tsel; }); if (i < 0) return;
        var r = rows[i];
        if (r.hasKids && r.open) { treeToggle(rowKey(r), false); renderDirs(); return; }
        for (var j = i - 1; j >= 0; j--) if (rows[j].level < r.level) { S.tsel = rowKey(rows[j]); renderDirs(); scrollSel(); return; }
    }
    function treeEnter() {
        var r = treeVisible().find(function (x) { return rowKey(x) === S.tsel; }); if (!r) return;
        if (r.grp) { treeToggle(r.key); renderDirs(); return; }
        if (r.link) { go(r.n); return; }
        if (r.n.kind === 'sec') { treeToggle(r.n.key); renderDirs(); return; }
        go(r.n);
    }
    function treePick(key) {
        var r = treeVisible().find(function (x) { return rowKey(x) === key; }); if (!r) return;
        if (r.link) { go(r.n); return; }
        if (r.grp) { S.tsel = key; treeToggle(key); renderDirs(); return; }
        if (r.n.kind === 'act') { go(r.n); return; }
        if (r.n.kind === 'sec') { S.tsel = key; treeToggle(key); renderDirs(); return; }
        // Módulo o submódulo: se elige (muestra su resumen) y despliega sus acciones.
        var was = S.tsel === key;
        S.tsel = key; if (!was || !S.exp[key]) S.exp[key] = true; else S.exp[key] = false;
        renderDirs();
    }
    function scrollSel() {
        var host = S.sheet ? document.querySelector('.sapnav-sheet') : panelEl;
        var el = host && host.querySelector('.sapnav-r.is-sel'); if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
    }

    /* ───────────── resumen del módulo ───────────── */
    function loadSummary(n) {
        if (!n || S.sum[n.key] || !cfg.summary) return;
        S.sum[n.key] = { loading: true };
        getJson(cfg.summary.replace('__KEY__', encodeURIComponent(n.key))).then(function (d) {
            S.sum[n.key] = d || {}; rerender();
        }).catch(function () { S.sum[n.key] = { error: true }; rerender(); });
    }
    function summaryHtml(n, big) {
        loadSummary(n);
        var d = S.sum[n.key] || {}, fav = isFav(n.key);
        var sec = n.path[0];
        var kpis = (d.figures || []).slice(0, 4).map(function (k) {
            return '<div class="sapnav-s__kpi"><span>' + esc(k.label) + '</span><b class="' + esc(k.tone || '') + '">' + esc(k.value) + '</b></div>';
        }).join('');
        var latest = (d.latest || []).slice(0, 3).map(function (it) {
            var inner = '<b>' + esc(it.label) + '</b><span>' + esc(it.meta || '') + '</span>';
            return it.url ? '<a class="sapnav-s__item" href="' + esc(it.url) + '">' + inner + '</a>' : '<div class="sapnav-s__item">' + inner + '</div>';
        }).join('');
        var desc = d.description || n.summary || '';
        var url = d.url || n.url;
        return '<div class="sapnav-s" aria-live="polite">' +
            '<div><div class="sapnav-s__eyebrow">' + esc(sec) + '</div><div class="sapnav-s__name">' + esc(d.title || n.label) + '</div><div class="sapnav-s__path">' + esc(n.path.join(' › ')) + '</div></div>' +
            (desc ? '<p class="sapnav-s__desc">' + esc(desc) + '</p>' : '') +
            (d.loading ? '<span class="sapnav-s__muted">Cargando cifras…</span>' : (kpis ? '<div class="sapnav-s__kpis">' + kpis + '</div>' : '')) +
            (latest ? '<div class="sapnav-s__latest"><span class="sapnav-s__eyebrow">Lo último</span>' + latest + '</div>' : '') +
            '<div class="sapnav-s__btns">' +
            (url ? '<a class="sapnav-btn1" href="' + esc(url) + '" data-sapnav-open="' + esc(n.key) + '">Abrir visualización</a>' : '') +
            '<button type="button" class="sapnav-btn2" data-star="' + esc(n.key) + '" aria-pressed="' + (fav ? 'true' : 'false') + '" title="' + (fav ? 'Quitar de favoritos' : 'Agregar a favoritos') + '" aria-label="' + (fav ? 'Quitar de favoritos' : 'Agregar a favoritos') + '">' +
            svg(P.star, big ? 16 : 15, fav ? 'currentColor' : 'none') + (big ? (fav ? 'Quitar de favoritos' : 'Agregar a favoritos') : '') + '</button>' +
            '</div></div>';
    }

    /* ───────────── Directorios: modo Columnas ───────────── */
    function colsHtml() {
        var secs = S.roots;
        if (!S.csec && secs.length) S.csec = secs[0].key;
        var sec = S.nodes[S.csec], mod = S.nodes[S.cmod], sub = S.nodes[S.csub];
        var fo = folders();
        var item = function (n, sel, onPath, col, extra) {
            var icon = n.kind === 'act' ? nodeIcon(n) : (fo ? (sel || onPath ? P.folderOpen : P.folder) : nodeIcon(n));
            return '<button type="button" class="sapnav-c__item' + (sel ? ' is-sel' : (onPath ? ' is-path' : '')) + (n.danger ? ' is-danger' : '') + (fo && n.kind !== 'act' ? ' is-folder' : '') + '" data-cpick="' + esc(n.key) + '" data-col="' + col + '">' +
                '<span class="sapnav-c__ico">' + svg(icon, 16) + '</span><span class="sapnav-r__label">' + esc(n.label) + '</span>' + pendTag(n) + (extra || '') + '</button>';
        };
        var chev = '<span class="sapnav-c__ico">' + svg(P.chevR, 14) + '</span>';
        var star = function (n) {
            var f = isFav(n.key);
            return '<button type="button" class="sapnav-star' + (f ? ' on' : '') + '" data-star="' + esc(n.key) + '" aria-pressed="' + (f ? 'true' : 'false') + '" aria-label="' + (f ? 'Quitar de favoritos' : 'Agregar a favoritos') + '" title="' + (f ? 'Quitar de favoritos' : 'Agregar a favoritos') + '">' + starSvg(f, 16) + '</button>';
        };
        var c1 = secs.map(function (s) { return item(s, S.cfocus === 0 && s.key === S.csec, s.key === S.csec, 0, chev); }).join('');
        var c2 = sec ? sec.kids.map(function (m) {
            return '<div class="sapnav-c__act">' + item(m, S.cfocus === 1 && m.key === S.cmod, m.key === S.cmod, 1, (isFav(m.key) ? '<span class="sapnav-c__favmark">' + svg(P.star, 14, 'currentColor') + '</span>' : '') + (m.kids.length ? chev : '')) + star(m) + '</div>';
        }).join('') : '';
        var c3 = mod ? mod.kids.map(function (k) {
            return '<div class="sapnav-c__act">' + item(k, S.cfocus === 2 && k.key === (S.csub || S.c3sel), k.key === S.csub, 2, k.kind === 'sub' ? chev : '') + star(k) + '</div>';
        }).join('') : '<p class="sapnav-c__msg">Elige un módulo para ver sus acciones.</p>';
        var c4 = '';
        if (sub) {
            c4 += '<div class="sapnav-c__head">Acciones de ' + esc(sub.label) + '</div>' +
                sub.kids.map(function (k) { return '<div class="sapnav-c__act">' + item(k, S.cfocus === 3 && k.key === S.c4sel, false, 3, k.kind === 'sub' ? chev : '') + star(k) + '</div>'; }).join('') +
                '<div class="sapnav-c__sep"></div>';
        }
        c4 += mod ? summaryHtml(sub || mod, true) : '<p class="sapnav-c__msg">Aquí aparece el resumen del módulo elegido: qué es, sus cifras clave y lo último que pasó.</p>';
        var recs = S.recents.slice(0, 6).map(function (r, i) { return '<button type="button" class="sapnav-chip" data-rec="' + i + '">' + esc(r.path || r.label) + '</button>'; }).join('');
        var favs = S.favs.map(function (k) { return S.nodes[k]; }).filter(Boolean).map(function (n) {
            return '<button type="button" class="sapnav-chip is-fav" data-go="' + esc(n.key) + '" title="' + esc(n.path.join(' › ')) + '">' + esc(n.path.length > 2 ? n.path.slice(-2).join(' › ') : n.path.join(' › ')) + '</button>';
        }).join('');
        return '<div class="sapnav-c__chips">' +
            '<div class="sapnav-c__chiprow"><span class="sapnav-c__chiplbl">' + svg(P.clock, 13) + 'RECIENTES</span>' + (recs || '<span class="sapnav-c__none">Aún no hay recientes.</span>') + '</div>' +
            '<div class="sapnav-c__chiprow"><span class="sapnav-c__chiplbl">' + svg(P.star, 13) + 'FAVORITOS</span>' + (favs || '<span class="sapnav-c__none">Marca un módulo con la estrella para tenerlo aquí.</span>') + '</div>' +
            '</div><div class="sapnav-c__grid">' +
            '<div class="sapnav-c__col' + (S.cfocus === 0 ? ' is-focus' : '') + '"><div class="sapnav-c__head">Sección</div>' + c1 + '</div>' +
            '<div class="sapnav-c__col' + (S.cfocus === 1 ? ' is-focus' : '') + '"><div class="sapnav-c__head">' + (sec ? 'Módulos de ' + esc(sec.label) : 'Módulo') + '</div>' + c2 + '</div>' +
            '<div class="sapnav-c__col' + (S.cfocus === 2 ? ' is-focus' : '') + '"><div class="sapnav-c__head">' + (mod ? 'Acciones de ' + esc(mod.label) : 'Acciones') + '</div>' + c3 + '</div>' +
            '<div class="sapnav-c__col' + (S.cfocus === 3 ? ' is-focus' : '') + '">' + c4 + '</div>' +
            '</div><div class="sapnav-c__foot">' +
            '<span><b class="k">↑ ↓</b> Moverse</span><span><b class="k">← →</b> Cambiar columna</span><span><b class="k">Enter</b> Abrir</span><span><b class="k">Esc</b> Cerrar</span><span><b class="k">' + (isMac() ? '⌘ K' : 'Ctrl K') + '</b> Enfocar el buscador</span>' +
            (role ? '<span class="sapnav-c__role">Rol: <b>' + esc(role) + '</b> · solo ves lo que tu rol permite</span>' : '<span class="sapnav-c__role">Solo ves lo que tu rol permite</span>') +
            '</div>';
    }
    function colItems(col) {
        if (col === 0) return S.roots;
        if (col === 1) return S.nodes[S.csec] ? S.nodes[S.csec].kids : [];
        if (col === 2) return S.nodes[S.cmod] ? S.nodes[S.cmod].kids : [];
        return S.nodes[S.csub] ? S.nodes[S.csub].kids : [];
    }
    function colSelKey(col) { return [S.csec, S.cmod, S.csub || S.c3sel, S.c4sel][col]; }
    function colPick(key, col, viaKey) {
        var n = S.nodes[key]; if (!n) return;
        S.cfocus = col;
        if (col === 0) { S.csec = key; S.cmod = null; S.csub = null; S.c3sel = null; S.c4sel = null; }
        else if (col === 1) { S.cmod = key; S.csub = null; S.c3sel = null; S.c4sel = null; loadSummary(n); }
        else if (col === 2) {
            if (n.kind === 'act') { S.c3sel = key; S.csub = null; if (!viaKey) { go(n); return; } }
            else { S.csub = key; S.c3sel = null; S.c4sel = null; loadSummary(n); }
        } else { S.c4sel = key; if (n.kind === 'act' && !viaKey) { go(n); return; } }
        renderDirs();
    }
    function colMove(delta) {
        var items = colItems(S.cfocus); if (!items.length) return;
        var cur = colSelKey(S.cfocus);
        var i = items.findIndex(function (n) { return n.key === cur; });
        i = i < 0 ? 0 : Math.max(0, Math.min(items.length - 1, i + delta));
        colPick(items[i].key, S.cfocus, true);
    }
    function colRight() {
        var next = S.cfocus + 1; if (next > 3) return;
        var items = colItems(next); if (!items.length) return;
        colPick(items[0].key, next, true);
    }
    function colLeft() { if (S.cfocus > 0) { S.cfocus -= 1; renderDirs(); } }
    function colEnter() {
        var n = S.nodes[colSelKey(S.cfocus)]; if (!n) return;
        if (n.kind === 'sec' || (n.kind === 'sub' && S.cfocus === 2)) { colRight(); return; }
        go(n);
    }

    /* ───────────── abrir / cerrar Directorios ───────────── */
    var colsEl = null;
    function ensureScrim(dim) {
        if (!scrim) {
            scrim = document.createElement('div'); scrim.className = 'sapnav-scrim';
            scrim.addEventListener('click', function () { closeAll(); });
            document.body.appendChild(scrim);
        }
        scrim.classList.toggle('is-dim', !!dim); scrim.hidden = false;
    }
    function renderDirs() {
        if (!S.dirs) return;
        if (S.sheet) { renderSheet(); return; }
        if (S.prefs.navMode === 'columnas' || !panelEl) {
            if (!colsEl) {
                colsEl = document.createElement('section'); colsEl.className = 'sapnav-c sapnav-x'; colsEl.setAttribute('role', 'dialog');
                colsEl.setAttribute('aria-label', 'Directorios del panel'); colsEl.tabIndex = -1;
                colsEl.addEventListener('click', onPanelClick); colsEl.addEventListener('keydown', onDirsKey);
                document.body.appendChild(colsEl);
            }
            if (!header) colsEl.style.top = '24px';
            colsEl.innerHTML = colsHtml();
            var sel = colsEl.querySelector('.sapnav-c__item.is-sel'); if (sel && sel.scrollIntoView) sel.scrollIntoView({ block: 'nearest' });
        } else {
            // Conserva la posición del scroll al abrir o cerrar carpetas (antes saltaba hacia arriba).
            var prev = panelEl.querySelector('.sapnav-t__tree'), st = prev ? prev.scrollTop : 0;
            panelEl.innerHTML = treeHtml(false);
            var tree = panelEl.querySelector('.sapnav-t__tree'); if (tree) tree.scrollTop = st;
        }
    }
    function openExplorer(focusKey) {
        ensureData().then(function () {
            closeMenu(); closeProfile();
            if (isMobile()) { openSheet('dirs', focusKey); return; }
            S.dirs = true;
            if (dirsBtn) dirsBtn.setAttribute('aria-expanded', 'true');
            var cols = S.prefs.navMode === 'columnas' || !panelEl;
            ensureScrim(cols);
            if (focusKey && S.nodes[focusKey]) {
                var n = S.nodes[focusKey];
                if (cols) {
                    var chain = []; var c = n; while (c) { chain.unshift(c); c = c.parent; }
                    S.csec = chain[0].key; S.cmod = null; S.csub = null; S.c3sel = null; S.c4sel = null; S.cfocus = 0;
                    if (chain[1]) { S.cmod = chain[1].key; S.cfocus = 1; }
                    if (chain[2] && chain[2].kind === 'sub') { S.csub = chain[2].key; S.cfocus = 2; }
                }
                else { S.exp[n.key] = true; S.tsel = n.key; }
            } else if (!cols && !S.tsel) {
                var cur = currentNode();
                if (cur) { var p = cur.parent; while (p) { S.exp[p.key] = true; p = p.parent; } S.tsel = cur.key; }
            }
            if (cols) { if (panelEl) panelEl.hidden = true; }
            else { panelEl.hidden = false; }
            renderDirs(); softRefresh();
            setTimeout(function () {
                if (cols && colsEl) colsEl.focus();
                else if (input && input.value && document.activeElement === input) { /* sigue escribiendo: filtra el árbol */ }
                else { var t = panelEl && panelEl.querySelector('[data-sapnav-tree]'); if (t) t.focus(); }
                scrollSel();
            }, 0);
        });
    }
    function closeDirs() {
        if (!S.dirs) return;
        S.dirs = false;
        if (dirsBtn) dirsBtn.setAttribute('aria-expanded', 'false');
        if (panelEl) { panelEl.hidden = true; panelEl.innerHTML = ''; }
        if (colsEl) { colsEl.remove(); colsEl = null; }
        if (scrim) scrim.hidden = true;
    }
    /* La página actual, para abrir el árbol ya ubicado (la acción cuya URL coincide más). */
    function currentNode() {
        var here = location.origin + location.pathname, best = null, bestLen = 0;
        S.order.forEach(function (n) {
            if (!n.url || n.kind === 'sec') return;
            var u; try { u = new URL(n.url, location.origin); } catch (e) { return; }
            var p = u.origin + u.pathname;
            if (here === p || here.indexOf(p.replace(/\/$/, '') + '/') === 0) { if (p.length > bestLen) { best = n; bestLen = p.length; } }
        });
        if (best && best.kind === 'act' && best.parent && best.parent.url === best.url) best = best.parent;
        return best;
    }

    /* ───────────── perfil ───────────── */
    var profBtn = header ? header.querySelector('[data-sapnav-profile]') : null;
    var profMenu = header ? header.querySelector('[data-sapnav-pmenu]') : null;
    function closeProfile() { if (profMenu && !profMenu.hidden) { profMenu.hidden = true; profBtn.setAttribute('aria-expanded', 'false'); } }
    function toggleProfile() {
        if (!profMenu) return;
        var open = profMenu.hidden; closeMenu(); closeDirs();
        profMenu.hidden = !open; profBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { var f = profMenu.querySelector('.sapnav__pitem'); if (f) f.focus(); }
    }

    /* ───────────── hojas a pantalla completa (celular) y buscador flotante ───────────── */
    var sheetEl = null;
    function openSheet(kind, focusKey) {
        ensureData().then(function () {
            closeMenu(); closeDirs(); closeProfile();
            S.sheet = kind; S.mstack = [];
            if (kind === 'dirs' && focusKey && S.nodes[focusKey]) {
                var n = S.nodes[focusKey];
                if (S.prefs.navMode === 'columnas') { var chain = []; var p = n; while (p) { chain.unshift(p.key); p = p.parent; } S.mstack = chain; }
                else { S.exp[n.key] = true; S.tsel = n.key; }
            }
            if (!sheetEl) {
                sheetEl = document.createElement('div'); sheetEl.className = 'sapnav-sheet sapnav-x'; sheetEl.setAttribute('role', 'dialog'); sheetEl.setAttribute('aria-modal', 'true');
                sheetEl.addEventListener('click', onSheetClick); sheetEl.addEventListener('input', onSheetInput); sheetEl.addEventListener('keydown', onSheetKey);
                document.body.appendChild(sheetEl);
            }
            sheetEl.classList.toggle('is-floating', kind === 'search' && !isMobile());
            if (kind === 'search' && !isMobile()) ensureScrim(true);
            sheetEl.setAttribute('aria-label', kind === 'search' ? 'Buscar módulo o acción' : 'Directorios');
            S.sheetQ = ''; S.menuIdx = 0;
            renderSheet(true);
            document.documentElement.style.overflow = isMobile() ? 'hidden' : '';
            softRefresh();
        });
    }
    function closeSheet() {
        if (!S.sheet) return;
        S.sheet = null; if (sheetEl) { sheetEl.remove(); sheetEl = null; }
        document.documentElement.style.overflow = '';
        if (scrim) scrim.hidden = true;
    }
    function renderSheet(first) {
        if (!sheetEl || !S.sheet) return;
        var backBtn = '<button type="button" class="sapnav-sheet__back" data-sheet-back aria-label="Atrás">' + svg(P.back, 20) + '</button>';
        if (S.sheet === 'search') {
            var keep = sheetEl.querySelector('.sapnav-sheet__input');
            if (!keep || first) {
                sheetEl.innerHTML = '<div class="sapnav-sheet__top">' + backBtn +
                    '<input type="search" class="sapnav-sheet__input" placeholder="Buscar módulo o acción…" autocomplete="off" spellcheck="false" aria-label="Buscar módulo o acción" value="' + esc(S.sheetQ || '') + '"></div>' +
                    '<div class="sapnav-sheet__body"><div class="sapnav-m__list" role="listbox" data-sheet-list></div><div class="sapnav-m__foot" data-sheet-foot></div></div>';
                var inp = sheetEl.querySelector('.sapnav-sheet__input'); setTimeout(function () { inp.focus(); }, 0);
            }
            var m = menuListHtml(S.sheetQ || '');
            sheetEl.querySelector('[data-sheet-list]').innerHTML = m.list;
            sheetEl.querySelector('[data-sheet-foot]').innerHTML = '<span>' + esc(m.count) + '</span><span><b>↑ ↓</b> moverse · <b>Enter</b> abrir · <b>Esc</b> cerrar</span>' +
                '<button type="button" class="sapnav-m__dirs" data-sapnav-todirs>Ver en Directorios</button>';
            return;
        }
        // Directorios
        if (S.prefs.navMode === 'columnas') {
            var top = S.mstack.length ? S.nodes[S.mstack[S.mstack.length - 1]] : null;
            var list = top ? top.kids : S.roots;
            var title = top ? top.label : 'Directorios';
            var crumbs = top ? ['Secciones'].concat(top.path).join(' › ') : 'Secciones';
            var rows = list.map(function (n) {
                var f = isFav(n.key), starable = n.kind !== 'sec';
                var drill = n.kind !== 'act' && n.kids.length;
                return '<div class="sapnav-c__act"><button type="button" class="sapnav-c__item' + (n.danger ? ' is-danger' : '') + (folders() && n.kind !== 'act' ? ' is-folder' : '') + '" data-mpick="' + esc(n.key) + '">' +
                    '<span class="sapnav-c__ico">' + svg(nodeIcon(n, false), 18) + '</span><span class="sapnav-r__label">' + esc(n.label) + '</span>' + pendTag(n) +
                    (drill ? '<span class="sapnav-c__ico">' + svg(P.chevR, 16) + '</span>' : '') + '</button>' +
                    (starable ? '<button type="button" class="sapnav-star' + (f ? ' on' : '') + '" data-star="' + esc(n.key) + '" aria-pressed="' + (f ? 'true' : 'false') + '" aria-label="' + (f ? 'Quitar de favoritos' : 'Agregar a favoritos') + '">' + starSvg(f, 18) + '</button>' : '') + '</div>';
            }).join('');
            if (top && (top.kind === 'mod' || top.kind === 'sub') && top.url) {
                rows = '<div class="sapnav-c__act"><button type="button" class="sapnav-c__item" data-mopen="' + esc(top.key) + '"><span class="sapnav-c__ico">' + svg(P.eye, 18) + '</span><span class="sapnav-r__label">Abrir ' + esc(top.label) + '</span></button></div>' + rows;
            }
            sheetEl.innerHTML = '<div class="sapnav-sheet__top">' + backBtn + '<div class="sapnav-sheet__title"><b>' + esc(title) + '</b><span class="sapnav-sheet__crumbs">' + esc(crumbs) + '</span></div></div>' +
                '<div class="sapnav-sheet__body">' + (rows || '<p class="sapnav-c__msg">Sin opciones.</p>') + '</div>';
        } else {
            var scroll = sheetEl.querySelector('.sapnav-sheet__body'); var st = scroll ? scroll.scrollTop : 0;
            sheetEl.innerHTML = '<div class="sapnav-sheet__top">' + backBtn + '<div class="sapnav-sheet__title"><b>Directorios</b><span class="sapnav-sheet__crumbs">Toca una sección para desplegarla</span></div></div>' +
                '<div class="sapnav-sheet__body">' + treeHtml(true) + '</div>';
            if (!first) { var b = sheetEl.querySelector('.sapnav-sheet__body'); if (b) b.scrollTop = st; }
        }
    }
    function onSheetInput(e) {
        if (!e.target.classList.contains('sapnav-sheet__input')) return;
        S.sheetQ = e.target.value; S.menuIdx = 0; renderSheet();
    }
    function onSheetKey(e) {
        if (e.key === 'Escape') {
            e.preventDefault();
            if (S.sheet === 'search' && S.sheetQ) { S.sheetQ = ''; var i = sheetEl.querySelector('.sapnav-sheet__input'); if (i) i.value = ''; renderSheet(); return; }
            closeSheet(); return;
        }
        if (S.sheet !== 'search') return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault(); var n = S.menuRows.length; if (!n) return;
            S.menuIdx = (S.menuIdx + (e.key === 'ArrowDown' ? 1 : -1) + n) % n; renderSheet();
            var a = sheetEl.querySelector('.sapnav-m__row.is-active'); if (a && a.scrollIntoView) a.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter') { e.preventDefault(); activateMenuRow(S.menuIdx); }
    }
    function onSheetClick(e) {
        var t = e.target.closest('button, a'); if (!t) return;
        if (t.hasAttribute('data-sheet-back')) {
            if (S.sheet === 'dirs' && S.prefs.navMode === 'columnas' && S.mstack.length) { S.mstack.pop(); renderSheet(); return; }
            closeSheet(); return;
        }
        if (t.hasAttribute('data-sapnav-todirs')) { var q = S.sheetQ; closeSheet(); if (input && q) input.value = q; openExplorer(); return; }
        if (t.hasAttribute('data-i')) { activateMenuRow(+t.getAttribute('data-i')); return; }
        if (t.hasAttribute('data-star')) { e.preventDefault(); toggleFav(t.getAttribute('data-star')); return; }
        if (t.hasAttribute('data-mopen')) { go(S.nodes[t.getAttribute('data-mopen')]); return; }
        if (t.hasAttribute('data-mpick')) {
            var n = S.nodes[t.getAttribute('data-mpick')]; if (!n) return;
            if (n.kind === 'act' || !n.kids.length) { go(n); return; }
            S.mstack.push(n.key); renderSheet(); var b = sheetEl.querySelector('.sapnav-sheet__body'); if (b) b.scrollTop = 0; return;
        }
        if (t.hasAttribute('data-toggle')) { treeToggle(t.getAttribute('data-toggle')); renderSheet(); return; }
        if (t.hasAttribute('data-pick')) {
            var key = t.getAttribute('data-pick'), r = treeVisible().find(function (x) { return rowKey(x) === key; }); if (!r) return;
            if (r.link || (!r.grp && r.n.kind === 'act')) { go(r.n); return; }
            if (!r.grp && (r.n.kind === 'mod' || r.n.kind === 'sub') && !r.hasKids) { go(r.n); return; }
            treeToggle(key); S.tsel = key; renderSheet(); return;
        }
        if (t.hasAttribute('data-sapnav-open')) { closeSheet(); }
    }

    /* ───────────── eventos del header ───────────── */
    function onPanelClick(e) {
        var t = e.target.closest('button, a'); if (!t) return;
        if (t.hasAttribute('data-star')) { e.preventDefault(); e.stopPropagation(); toggleFav(t.getAttribute('data-star')); return; }
        if (t.hasAttribute('data-toggle')) { var k = t.getAttribute('data-toggle'); treeToggle(k); S.tsel = k; renderDirs(); return; }
        if (t.hasAttribute('data-pick')) { treePick(t.getAttribute('data-pick')); return; }
        if (t.hasAttribute('data-cpick')) { colPick(t.getAttribute('data-cpick'), +t.getAttribute('data-col'), false); return; }
        if (t.hasAttribute('data-rec')) { var r = S.recents[+t.getAttribute('data-rec')]; if (r) goRecent(r); return; }
        if (t.hasAttribute('data-go')) { go(S.nodes[t.getAttribute('data-go')]); return; }
        if (t.hasAttribute('data-sapnav-open')) { var n = S.nodes[t.getAttribute('data-sapnav-open')]; if (n) { e.preventDefault(); go(n); } }
    }
    function onDirsKey(e) {
        if (!S.dirs || S.sheet) return false;
        var cols = S.prefs.navMode === 'columnas' || !panelEl;
        var k = e.key;
        if (k === 'Escape') {
            e.preventDefault();
            if (input && input.value && !cols) { input.value = ''; renderDirs(); return true; }
            closeDirs(); if (dirsBtn) dirsBtn.focus(); return true;
        }
        var map = cols
            ? { ArrowDown: function () { colMove(1); }, ArrowUp: function () { colMove(-1); }, ArrowRight: colRight, ArrowLeft: colLeft, Enter: colEnter }
            : { ArrowDown: function () { treeMove(1); }, ArrowUp: function () { treeMove(-1); }, ArrowRight: treeRight, ArrowLeft: treeLeft, Enter: treeEnter };
        if (map[k]) {
            // En el campo de búsqueda, ← → mueven el cursor del texto.
            if (e.target === input && (k === 'ArrowLeft' || k === 'ArrowRight')) return false;
            e.preventDefault(); map[k](); return true;
        }
        return false;
    }

    if (header) {
        var kbd = header.querySelector('[data-sapnav-kbd]'); if (kbd && isMac()) kbd.textContent = '⌘ K';
        setData(data);

        input.addEventListener('focus', function () { if (!S.dirs) openMenu(); });
        input.addEventListener('click', function () { if (!S.dirs && !S.menu) openMenu(); });
        input.addEventListener('input', function () {
            if (S.dirs && S.prefs.navMode !== 'columnas') { S.tsel = null; renderDirs(); return; }
            if (S.dirs) closeDirs();
            if (!S.menu) openMenu(); else { S.menuIdx = 0; renderMenu(); }
        });
        input.addEventListener('keydown', function (e) {
            if (S.dirs) { onDirsKey(e); return; }
            if (e.key === 'Escape') { e.preventDefault(); if (input.value) { input.value = ''; S.menuIdx = 0; renderMenu(); } else { closeMenu(); input.blur(); } return; }
            if (!S.menu) { if (e.key === 'ArrowDown' || e.key === 'Enter') { e.preventDefault(); openMenu(); } return; }
            var n = S.menuRows.length;
            if (e.key === 'ArrowDown') { e.preventDefault(); if (n) { S.menuIdx = (S.menuIdx + 1) % n; renderMenu(); } }
            else if (e.key === 'ArrowUp') { e.preventDefault(); if (n) { S.menuIdx = (S.menuIdx - 1 + n) % n; renderMenu(); } }
            else if (e.key === 'Enter') { e.preventDefault(); activateMenuRow(S.menuIdx); }
            else if (e.key === 'Tab') closeMenu();
        });
        menuEl.addEventListener('mousedown', function (e) { e.preventDefault(); }); // no perder el foco del campo
        menuEl.addEventListener('click', function (e) {
            var t = e.target.closest('button'); if (!t) return;
            if (t.hasAttribute('data-sapnav-todirs')) { openExplorer(); return; }
            if (t.hasAttribute('data-i')) activateMenuRow(+t.getAttribute('data-i'));
        });
        menuEl.addEventListener('mousemove', function (e) {
            var t = e.target.closest('[data-i]'); if (!t) return;
            var i = +t.getAttribute('data-i'); if (i !== S.menuIdx) { S.menuIdx = i; menuEl.querySelectorAll('.sapnav-m__row').forEach(function (el, j) { el.classList.toggle('is-active', j === i); el.setAttribute('aria-selected', j === i ? 'true' : 'false'); var en = el.querySelector('.sapnav-m__enter'); if (en) en.innerHTML = j === i ? '<span>Enter ↵</span>' : ''; }); }
        });
        dirsBtn.addEventListener('click', function () { if (S.dirs) closeDirs(); else openExplorer(); });
        dirsBtn.addEventListener('keydown', function (e) { if (S.dirs) onDirsKey(e); });
        panelEl.addEventListener('click', onPanelClick);
        panelEl.addEventListener('keydown', function (e) { onDirsKey(e); });
        if (profBtn) profBtn.addEventListener('click', function (e) { e.stopPropagation(); toggleProfile(); });
        if (profMenu) profMenu.addEventListener('keydown', function (e) {
            var items = [].slice.call(profMenu.querySelectorAll('.sapnav__pitem')), i = items.indexOf(document.activeElement);
            if (e.key === 'Escape') { closeProfile(); profBtn.focus(); }
            else if (e.key === 'ArrowDown') { e.preventDefault(); (items[i + 1] || items[0]).focus(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); (items[i - 1] || items[items.length - 1]).focus(); }
        });
        var ms = header.querySelector('[data-sapnav-msearch]'); if (ms) ms.addEventListener('click', function () { openSheet('search'); });
        var md = header.querySelector('[data-sapnav-mdirs]'); if (md) md.addEventListener('click', function () { openSheet('dirs'); });

        document.addEventListener('click', function (e) {
            if (S.menu && !e.target.closest('.sapnav__searchwrap')) closeMenu();
            if (profMenu && !profMenu.hidden && !e.target.closest('.sapnav__profile-wrap')) closeProfile();
        });
        window.addEventListener('resize', function () { if (S.dirs && isMobile()) closeDirs(); });
    }

    /* Ctrl/⌘ K: con header, enfoca el buscador (y no abre la paleta vieja). Sin header, la paleta de siempre sigue igual. */
    window.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 'k' || e.key === 'K')) {
            if (!header) return;
            e.preventDefault(); e.stopImmediatePropagation();
            if (isMobile()) { openSheet('search'); return; }
            closeDirs(); input.focus(); input.select(); openMenu();
            return;
        }
        if (e.key === 'Escape') {
            if (S.sheet) return; // la hoja lo maneja
            if (S.dirs && !(panelEl && panelEl.contains(e.target)) && !(colsEl && colsEl.contains(e.target)) && e.target !== input && e.target !== dirsBtn) { closeDirs(); }
            closeProfile();
        }
    }, true);

    function open() {
        if (header && !isMobile()) { closeDirs(); input.focus(); openMenu(); return; }
        openSheet('search');
    }
    function closeAll() { closeMenu(); closeDirs(); closeProfile(); closeSheet(); }

    function setPrefs(p) {
        S.prefs = Object.assign({}, S.prefs, p || {});
        if (header) { header.setAttribute('data-pos', S.prefs.position); header.setAttribute('data-mode', S.prefs.navMode); header.setAttribute('data-icons', S.prefs.iconStyle); }
        var lbl = header && header.querySelector('[data-sapnav-preflabel]');
        if (lbl) lbl.textContent = (S.prefs.navMode === 'columnas' ? 'Columnas' : 'Árbol (una columna)') + ' · ' + (S.prefs.iconStyle === 'carpetas' ? 'Carpetas' : 'Íconos');
        closeDirs();
    }

    window.SAP_NAV = { setPrefs: setPrefs, open: open, openExplorer: function (key) { if (!header && !isMobile()) { S.prefs.navMode = 'columnas'; } openExplorer(key); }, close: closeAll };
})();

/*
 * Campana del header único: el panel de notificaciones (resources/js/admin/notifications.js) se
 * pensó para el menú lateral y abre a la derecha del botón. Con el header arriba se recoloca debajo
 * de la campana, alineado a la derecha, sin tocar el bundle de Vite.
 */
(function () {
    function placeBelowBell() {
        var btn = document.getElementById('eqNotifBtn');
        var panel = document.querySelector('.eq-notif-panel');
        if (!btn || !panel || panel.hidden || !btn.closest('.sapnav')) return;
        var r = btn.getBoundingClientRect();
        var w = panel.offsetWidth;
        var left = Math.min(r.right - w, window.innerWidth - w - 8);
        panel.style.left = Math.max(8, left) + 'px';
        panel.style.top = (r.bottom + 8) + 'px';
    }
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('#eqNotifBtn')) setTimeout(placeBelowBell, 0);
    });
    window.addEventListener('resize', function () { setTimeout(placeBelowBell, 0); });
})();
