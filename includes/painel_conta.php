<?php
// Painel azul ao lado dos formulários de entrar e de criar conta:
// o que a pessoa ganha com a conta, em linguagem simples.
if (!isset($titulo_pagina)) {
    exit; // não é uma página: só funciona incluído por outra
}
?>
<aside class="conta-lado" aria-label="Para que serve a conta">
    <div>
        <h2>Com a sua conta você pode:</h2>
        <ul>
            <li><i class="bi bi-camera" aria-hidden="true"></i> Avisar a prefeitura sobre problemas na sua rua, com foto.</li>
            <li><i class="bi bi-bell" aria-hidden="true"></i> Acompanhar cada passo até o problema ser resolvido.</li>
            <li><i class="bi bi-shield-check" aria-hidden="true"></i> Seus dados ficam protegidos: o público vê só o problema, não você.</li>
        </ul>
    </div>
    <svg viewBox="0 0 520 120" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
        <circle cx="400" cy="96" r="46" fill="#ffb347"/>
        <g fill="#0a3d62">
            <rect x="0" y="96" width="520" height="24"/>
            <rect x="190" y="40" width="14" height="70"/><polygon points="190,40 197,22 204,40"/>
            <rect x="242" y="40" width="14" height="70"/><polygon points="242,40 249,22 256,40"/>
            <rect x="204" y="60" width="38" height="50"/><polygon points="204,60 223,46 242,60"/>
            <rect x="70" y="50" width="4" height="60"/><rect x="62" y="44" width="20" height="8"/>
            <rect x="120" y="58" width="4" height="52"/><rect x="112" y="52" width="20" height="8"/>
        </g>
        <g fill="#1f8a4c"><circle cx="470" cy="88" r="16"/><circle cx="310" cy="92" r="14"/></g>
    </svg>
</aside>
