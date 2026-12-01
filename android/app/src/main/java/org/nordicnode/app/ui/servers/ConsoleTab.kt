package org.nordicnode.app.ui.servers

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.text.selection.SelectionContainer
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.Icon
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.launch
import org.nordicnode.app.data.Api
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.ClientServer
import org.nordicnode.app.ui.theme.Mono
import org.nordicnode.app.ui.theme.NN

@Composable
fun ConsoleTab(app: AppState, server: ClientServer, live: LiveServer, toast: (String) -> Unit) {
    val scope = rememberCoroutineScope()
    val list = rememberLazyListState()
    var command by remember { mutableStateOf("") }
    val history = remember { mutableListOf<String>() }

    LaunchedEffect(live.lines.size) {
        if (live.lines.isNotEmpty()) list.animateScrollToItem(live.lines.size - 1)
    }

    fun send() {
        val cmd = command.trim()
        if (cmd.isEmpty()) return
        command = ""
        history.add(cmd)
        val socket = live.socket
        if (live.connected && socket != null) {
            socket.command(cmd)
        } else {
            scope.launch {
                try { app.api.post("/api/client/servers/${server.identifier}/command", Api.body("command" to cmd)) }
                catch (e: Exception) { toast(e.message ?: "Kommandoen kunne ikke sendes.") }
            }
        }
    }

    Column(Modifier.fillMaxSize().imePadding().padding(12.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(horizontal = 4.dp, vertical = 4.dp)) {
            Box(Modifier.size(8.dp).clip(CircleShape).background(if (live.connected) NN.Good else NN.Warn))
            Spacer(Modifier.width(8.dp))
            Text(if (live.connected) "Forbundet til konsollen" else (live.socketMessage ?: "Forbinder…"), color = NN.Muted, fontSize = 12.sp)
        }
        Box(
            Modifier.weight(1f).fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Color(0xFF050506))
                .border(1.dp, NN.Line, RoundedCornerShape(14.dp)),
        ) {
            SelectionContainer {
                LazyColumn(state = list, modifier = Modifier.fillMaxSize().padding(10.dp)) {
                    itemsIndexed(live.lines) { _, line ->
                        Text(
                            line, fontFamily = Mono, fontSize = 11.5.sp, lineHeight = 16.sp,
                            color = when {
                                line.startsWith("[Fejl]") || line.contains("ERROR", true) -> NN.Bad
                                line.contains("WARN", true) -> NN.Warn
                                line.startsWith("[NordicNode]") -> NN.Accent
                                else -> Color(0xFFD4D4D8)
                            },
                        )
                    }
                }
            }
            if (live.lines.isEmpty()) Text("Ingen output endnu.", color = NN.Dim, modifier = Modifier.align(Alignment.Center))
        }
        Spacer(Modifier.size(10.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            OutlinedTextField(
                value = command, onValueChange = { command = it },
                modifier = Modifier.weight(1f),
                placeholder = { Text("Skriv en kommando…", fontFamily = Mono) },
                singleLine = true,
                textStyle = androidx.compose.ui.text.TextStyle(fontFamily = Mono, fontSize = 14.sp, color = NN.Text),
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Send, autoCorrectEnabled = false),
                keyboardActions = KeyboardActions(onSend = { send() }),
                shape = RoundedCornerShape(14.dp),
            )
            Spacer(Modifier.width(8.dp))
            FilledIconButton(onClick = { send() }, modifier = Modifier.size(52.dp), shape = RoundedCornerShape(14.dp)) {
                Icon(Icons.AutoMirrored.Filled.Send, "Send")
            }
        }
    }
}
