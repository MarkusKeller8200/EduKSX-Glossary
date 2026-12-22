<?php

use App\Http\Middleware\CountUsage;
use App\Http\Middleware\McpEnabled;
use App\Http\Middleware\McpServiceToken;
use App\Mcp\GlossaryServer;
use Laravel\Mcp\Facades\Mcp;

// MCP-Server (#261, DEC-029): Streamable HTTP unter /mcp, Phase 1 öffentlich lesen. Begrenzer 60 Anfragen pro Minute
// und IP-Adresse (O5); abschaltbar in den Einstellungen (O2). Keine Sitzung, kein Cookie, keine Protokollierung der
// Eingaben (M9). Phase 2 (#491): freiwilliges Token eines Servicekontos, Begrenzer dann je Token. Dazu je Herkunft
// höchstens 300 pro Minute, vor der Prüfung des Tokens, damit auch ungültige Tokens zählen (#776, KW10 e).
Mcp::web('/mcp', GlossaryServer::class)->middleware([McpEnabled::class, 'throttle:mcp-herkunft', McpServiceToken::class, 'throttle:mcp', CountUsage::class.':mcp']);
