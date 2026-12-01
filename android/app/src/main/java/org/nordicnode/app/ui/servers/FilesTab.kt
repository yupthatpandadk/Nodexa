package org.nordicnode.app.ui.servers

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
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
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.CreateNewFolder
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Description
import androidx.compose.material.icons.filled.DriveFileRenameOutline
import androidx.compose.material.icons.filled.Folder
import androidx.compose.material.icons.automirrored.filled.InsertDriveFile
import androidx.compose.material.icons.filled.MoreVert
import androidx.compose.material.icons.filled.NoteAdd
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Save
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.ClientServer
import org.nordicnode.app.data.FileEntry
import org.nordicnode.app.data.a
import org.nordicnode.app.data.attrs
import org.nordicnode.app.data.bytes
import org.nordicnode.app.data.dateTime
import org.nordicnode.app.ui.ConfirmDialog
import org.nordicnode.app.ui.EmptyState
import org.nordicnode.app.ui.ErrorView
import org.nordicnode.app.ui.Load
import org.nordicnode.app.ui.rememberLoader
import org.nordicnode.app.ui.theme.Mono
import org.nordicnode.app.ui.theme.NN

private fun join(dir: String, name: String) = (if (dir.endsWith("/")) dir else "$dir/") + name

@Composable
fun FilesTab(app: AppState, server: ClientServer, toast: (String) -> Unit) {
    var dir by rememberSaveable { mutableStateOf("/") }
    var editing by rememberSaveable { mutableStateOf<String?>(null) }
    var creatingFile by remember { mutableStateOf(false) }

    val path = editing
    if (path != null || creatingFile) {
        Editor(app, server, dir, path, toast, close = { editing = null; creatingFile = false })
        return
    }

    val scope = rememberCoroutineScope()
    val loader = rememberLoader(dir) {
        app.api.get("/api/client/servers/${server.identifier}/files/list", mapOf("directory" to dir)).a("data")
            .map { FileEntry.from(it.attrs()) }
            .sortedWith(compareBy<FileEntry> { it.isFile }.thenBy { it.name.lowercase() })
    }
    var newFolder by remember { mutableStateOf(false) }
    var renaming by remember { mutableStateOf<FileEntry?>(null) }
    var deleting by remember { mutableStateOf<FileEntry?>(null) }

    fun act(done: String, block: suspend () -> Unit) {
        scope.launch {
            try { block(); toast(done); loader.reload(silent = true) } catch (e: Exception) { toast(e.message ?: "Det lykkedes ikke.") }
        }
    }

    Column(Modifier.fillMaxSize()) {
        Row(Modifier.fillMaxWidth().padding(horizontal = 8.dp, vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
            IconButton(onClick = { dir = dir.trimEnd('/').substringBeforeLast('/', "").ifEmpty { "/" } }, enabled = dir != "/") {
                Icon(Icons.AutoMirrored.Filled.ArrowBack, "Op")
            }
            Text(
                "/home/container" + (if (dir == "/") "" else dir), fontFamily = Mono, fontSize = 12.sp, color = NN.Muted,
                maxLines = 1, modifier = Modifier.weight(1f).horizontalScroll(rememberScrollState()),
            )
            IconButton(onClick = { loader.reload(silent = true) }) { Icon(Icons.Default.Refresh, "Opdatér") }
            IconButton(onClick = { creatingFile = true }) { Icon(Icons.Default.NoteAdd, "Ny fil") }
            IconButton(onClick = { newFolder = true }) { Icon(Icons.Default.CreateNewFolder, "Ny mappe") }
        }
        HorizontalDivider(color = NN.Line)
        when (val s = loader.state) {
            is Load.Loading -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            is Load.Err -> ErrorView(s.message) { loader.reload() }
            is Load.Ok -> LazyColumn(Modifier.fillMaxSize()) {
                if (s.value.isEmpty()) item { EmptyState(Icons.Default.Folder, "Mappen er tom.") }
                items(s.value, key = { it.name }) { f ->
                    FileRow(
                        f,
                        onOpen = {
                            if (!f.isFile) dir = join(dir, f.name)
                            else if (f.isText && f.size <= 4_000_000) editing = join(dir, f.name)
                            else toast("Filen kan ikke åbnes i appen. Brug SFTP eller hjemmesiden.")
                        },
                        onRename = { renaming = f },
                        onDelete = { deleting = f },
                    )
                }
            }
        }
    }

    if (newFolder) NameDialog("Ny mappe", "", "Opret", onDismiss = { newFolder = false }) { name ->
        act("Mappen er oprettet.") {
            app.api.post("/api/client/servers/${server.identifier}/files/create-folder", buildJsonObject { put("root", dir); put("name", name) })
        }
    }
    renaming?.let { f ->
        NameDialog("Omdøb", f.name, "Gem", onDismiss = { renaming = null }) { name ->
            act("Omdøbt.") {
                app.api.put("/api/client/servers/${server.identifier}/files/rename", buildJsonObject {
                    put("root", dir)
                    put("files", JsonArray(listOf(buildJsonObject { put("from", f.name); put("to", name) })))
                })
            }
        }
    }
    deleting?.let { f ->
        ConfirmDialog("Slet ${f.name}?", if (f.isFile) "Filen slettes permanent." else "Mappen og alt indhold slettes permanent.", "Slet", danger = true, onDismiss = { deleting = null }) {
            act("Slettet.") {
                app.api.post("/api/client/servers/${server.identifier}/files/delete", buildJsonObject {
                    put("root", dir); put("files", JsonArray(listOf(JsonPrimitive(f.name))))
                })
            }
        }
    }
}

@Composable
private fun FileRow(f: FileEntry, onOpen: () -> Unit, onRename: () -> Unit, onDelete: () -> Unit) {
    var menu by remember { mutableStateOf(false) }
    Row(Modifier.fillMaxWidth().clickable(onClick = onOpen).padding(start = 16.dp, end = 4.dp, top = 10.dp, bottom = 10.dp), verticalAlignment = Alignment.CenterVertically) {
        Icon(
            if (!f.isFile) Icons.Default.Folder else if (f.isText) Icons.Default.Description else Icons.AutoMirrored.Filled.InsertDriveFile, null,
            tint = if (!f.isFile) NN.Warn else NN.Muted,
        )
        Spacer(Modifier.width(14.dp))
        Column(Modifier.weight(1f)) {
            Text(f.name, fontWeight = FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text((if (f.isFile) bytes(f.size) + " · " else "") + dateTime(f.modified), color = NN.Dim, fontSize = 12.sp)
        }
        Box {
            IconButton(onClick = { menu = true }) { Icon(Icons.Default.MoreVert, "Mere", tint = NN.Dim) }
            DropdownMenu(expanded = menu, onDismissRequest = { menu = false }) {
                DropdownMenuItem(text = { Text("Omdøb") }, leadingIcon = { Icon(Icons.Default.DriveFileRenameOutline, null) }, onClick = { menu = false; onRename() })
                DropdownMenuItem(text = { Text("Slet", color = NN.Bad) }, leadingIcon = { Icon(Icons.Default.Delete, null, tint = NN.Bad) }, onClick = { menu = false; onDelete() })
            }
        }
    }
}

@Composable
private fun NameDialog(title: String, initial: String, confirm: String, onDismiss: () -> Unit, onConfirm: (String) -> Unit) {
    var name by remember { mutableStateOf(initial) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = { OutlinedTextField(name, { name = it }, singleLine = true, label = { Text("Navn") }) },
        confirmButton = { TextButton(enabled = name.isNotBlank() && !name.contains('/'), onClick = { onDismiss(); onConfirm(name.trim()) }) { Text(confirm) } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Annullér") } },
    )
}

@Composable
private fun Editor(app: AppState, server: ClientServer, dir: String, path: String?, toast: (String) -> Unit, close: () -> Unit) {
    val scope = rememberCoroutineScope()
    var name by remember { mutableStateOf(path?.substringAfterLast('/') ?: "") }
    var text by remember { mutableStateOf<String?>(if (path == null) "" else null) }
    var original by remember { mutableStateOf("") }
    var error by remember { mutableStateOf<String?>(null) }
    var saving by remember { mutableStateOf(false) }
    var confirmClose by remember { mutableStateOf(false) }

    LaunchedEffect(path) {
        if (path != null) {
            try {
                val content = app.api.getText("/api/client/servers/${server.identifier}/files/contents", mapOf("file" to path))
                text = content; original = content
            } catch (e: Exception) { error = e.message }
        }
    }

    fun save() {
        val target = path ?: join(dir, name.trim())
        if (name.isBlank()) { toast("Giv filen et navn."); return }
        saving = true
        scope.launch {
            try {
                app.api.postText("/api/client/servers/${server.identifier}/files/write", mapOf("file" to target), text.orEmpty())
                original = text.orEmpty()
                toast("Gemt.")
                if (path == null) close()
            } catch (e: Exception) { toast(e.message ?: "Filen kunne ikke gemmes.") }
            saving = false
        }
    }

    Column(Modifier.fillMaxSize().imePadding()) {
        Row(Modifier.fillMaxWidth().padding(horizontal = 4.dp), verticalAlignment = Alignment.CenterVertically) {
            IconButton(onClick = { if (text != original) confirmClose = true else close() }) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Luk") }
            if (path == null) {
                OutlinedTextField(name, { name = it.replace("/", "") }, singleLine = true, placeholder = { Text("filnavn.txt") }, modifier = Modifier.weight(1f).padding(vertical = 4.dp))
            } else {
                Text(name, fontFamily = Mono, fontSize = 13.sp, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
            IconButton(onClick = { save() }, enabled = !saving && text != null) {
                if (saving) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp) else Icon(Icons.Default.Save, "Gem", tint = if (text != original || path == null) NN.Accent else NN.Muted)
            }
        }
        HorizontalDivider(color = NN.Line)
        when {
            error != null -> ErrorView(error!!)
            text == null -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            else -> androidx.compose.foundation.text.BasicTextField(
                value = text!!,
                onValueChange = { text = it },
                modifier = Modifier.fillMaxSize().background(androidx.compose.ui.graphics.Color(0xFF050506)).padding(12.dp)
                    .horizontalScroll(rememberScrollState()),
                textStyle = TextStyle(fontFamily = Mono, fontSize = 12.5.sp, lineHeight = 18.sp, color = NN.Text),
                cursorBrush = androidx.compose.ui.graphics.SolidColor(NN.Accent),
            )
        }
    }
    if (confirmClose) ConfirmDialog("Kassér ændringer?", "Du har ændringer, der ikke er gemt.", "Kassér", danger = true, onDismiss = { confirmClose = false }) { close() }
}
