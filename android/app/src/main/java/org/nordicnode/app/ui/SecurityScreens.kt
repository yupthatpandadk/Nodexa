package org.nordicnode.app.ui

import android.graphics.Bitmap
import android.widget.Toast
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Email
import androidx.compose.material.icons.filled.Key
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.PhoneAndroid
import androidx.compose.material.icons.filled.Security
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.google.zxing.BarcodeFormat
import com.google.zxing.qrcode.QRCodeWriter
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonObject
import org.nordicnode.app.data.Api
import org.nordicnode.app.data.ApiException
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.a
import org.nordicnode.app.data.attrs
import org.nordicnode.app.data.dateTime
import org.nordicnode.app.data.o
import org.nordicnode.app.data.s
import org.nordicnode.app.data.str
import org.nordicnode.app.ui.theme.NN

/** Danish wording for the panel's English validation errors. */
private fun friendly(e: Exception): String {
    val m = e.message.orEmpty()
    return when {
        m.contains("password", true) && (m.contains("valid", true) || m.contains("incorrect", true) || m.contains("match", true)) -> "Adgangskoden er forkert."
        m.contains("confirmation", true) -> "De to nye adgangskoder er ikke ens."
        m.contains("at least 8", true) || m.contains("min", true) && m.contains("8") -> "Den nye adgangskode skal være mindst 8 tegn."
        m.contains("email", true) && m.contains("taken", true) -> "E-mailen er allerede i brug."
        m.contains("email", true) && m.contains("valid", true) -> "Skriv en gyldig e-mail."
        m.contains("too many", true) -> "Du har ændret e-mail for mange gange i dag. Prøv igen i morgen."
        m.contains("token", true) || m.contains("code", true) -> "Koden er forkert eller udløbet."
        e is ApiException -> m.ifBlank { "Noget gik galt." }
        else -> "Kunne ikke kontakte hjemmesiden."
    }
}

@Composable
private fun PasswordField(value: String, onChange: (String) -> Unit, label: String, done: Boolean = false) {
    var reveal by remember { mutableStateOf(false) }
    OutlinedTextField(
        value = value, onValueChange = onChange, label = { Text(label) },
        leadingIcon = { Icon(Icons.Default.Lock, null) },
        trailingIcon = {
            IconButton(onClick = { reveal = !reveal }) {
                Icon(if (reveal) Icons.Default.VisibilityOff else Icons.Default.Visibility, if (reveal) "Skjul" else "Vis")
            }
        },
        visualTransformation = if (reveal) VisualTransformation.None else PasswordVisualTransformation(),
        singleLine = true,
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = if (done) ImeAction.Done else ImeAction.Next),
        modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp),
    )
}

@Composable
private fun ActionButton(text: String, busy: Boolean, enabled: Boolean = true, danger: Boolean = false, onClick: () -> Unit) {
    Button(
        onClick = onClick, enabled = enabled && !busy,
        modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp),
        colors = ButtonDefaults.buttonColors(containerColor = if (danger) NN.Bad else NN.Accent, contentColor = Color.White),
    ) {
        if (busy) CircularProgressIndicator(Modifier.size(18.dp), color = Color.White, strokeWidth = 2.dp) else Text(text)
    }
}

@Composable
private fun ErrorText(text: String?) {
    if (text != null) Text(text, color = NN.Bad, fontSize = 13.sp)
}

// ---------------------------------------------------------------- Account settings

@Composable
fun AccountSettingsScreen(app: AppState, back: () -> Unit) {
    val p = app.profile ?: return
    Scaffold(containerColor = NN.Bg, topBar = { TopBar("Kontoindstillinger", onBack = back) }) { padding ->
        Column(
            Modifier.fillMaxSize().padding(padding).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            SectionTitle("E-mail")
            EmailCard(app, p.email)
            SectionTitle("Adgangskode")
            PasswordCard(app)
            SectionTitle("Totrinsbekræftelse")
            TwoFactorCard(app, p.twoFactor)
        }
    }
}

private suspend fun refreshProfile(app: AppState) {
    runCatching { app.updateProfile(app.api.get("/api/mobile/auth/me").o("data")) }
}

@Composable
private fun EmailCard(app: AppState, current: String) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var email by remember(current) { mutableStateOf(current) }
    var password by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    Card {
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            OutlinedTextField(
                value = email, onValueChange = { email = it.trim() }, label = { Text("E-mail") },
                leadingIcon = { Icon(Icons.Default.Email, null) }, singleLine = true,
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next),
                modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp),
            )
            PasswordField(password, { password = it }, "Nuværende adgangskode", done = true)
            ErrorText(error)
            ActionButton("Gem e-mail", busy, enabled = email.contains("@") && email != current && password.isNotEmpty()) {
                scope.launch {
                    busy = true; error = null
                    try {
                        app.api.put("/api/client/account/email", Api.body("email" to email, "password" to password))
                        refreshProfile(app)
                        password = ""
                        Toast.makeText(context, "E-mailen er opdateret.", Toast.LENGTH_SHORT).show()
                    } catch (e: Exception) { error = friendly(e) }
                    busy = false
                }
            }
        }
    }
}

@Composable
private fun PasswordCard(app: AppState) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var current by remember { mutableStateOf("") }
    var next by remember { mutableStateOf("") }
    var confirm by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    Card {
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            PasswordField(current, { current = it }, "Nuværende adgangskode")
            PasswordField(next, { next = it }, "Ny adgangskode")
            PasswordField(confirm, { confirm = it }, "Gentag ny adgangskode", done = true)
            Text("Mindst 8 tegn. Du bliver logget ud af hjemmesiden på andre enheder, men appen forbliver logget ind.", color = NN.Dim, fontSize = 12.sp)
            ErrorText(error)
            ActionButton("Skift adgangskode", busy, enabled = current.isNotEmpty() && next.length >= 8 && confirm.isNotEmpty()) {
                if (next != confirm) { error = "De to nye adgangskoder er ikke ens."; return@ActionButton }
                scope.launch {
                    busy = true; error = null
                    try {
                        app.api.put("/api/client/account/password", Api.body(
                            "current_password" to current, "password" to next, "password_confirmation" to confirm,
                        ))
                        current = ""; next = ""; confirm = ""
                        Toast.makeText(context, "Adgangskoden er skiftet.", Toast.LENGTH_SHORT).show()
                    } catch (e: Exception) { error = friendly(e) }
                    busy = false
                }
            }
        }
    }
}

private fun qr(text: String, size: Int = 512): Bitmap {
    val matrix = QRCodeWriter().encode(text, BarcodeFormat.QR_CODE, size, size)
    val pixels = IntArray(size * size) { i -> if (matrix[i % size, i / size]) 0xFF000000.toInt() else 0xFFFFFFFF.toInt() }
    return Bitmap.createBitmap(pixels, size, size, Bitmap.Config.ARGB_8888)
}

@Composable
private fun TwoFactorCard(app: AppState, enabled: Boolean) {
    val scope = rememberCoroutineScope()
    val uri = LocalUriHandler.current
    val clipboard = LocalClipboardManager.current
    val context = LocalContext.current
    var setup by remember { mutableStateOf<Pair<String, String>?>(null) } // otpauth url, secret
    var code by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var recovery by remember { mutableStateOf<List<String>?>(null) }

    Card {
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                IconBadge(Icons.Default.Security, if (enabled) NN.Good else NN.Warn)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(if (enabled) "Slået til" else "Slået fra", fontWeight = FontWeight.SemiBold)
                    Text(
                        if (enabled) "Du skal bruge en kode fra din godkendelses-app, når du logger ind."
                        else "Beskyt din konto med en kode fra en godkendelses-app.",
                        color = NN.Muted, fontSize = 13.sp,
                    )
                }
            }

            val codes = recovery
            if (codes != null) {
                Text("Gem dine gendannelseskoder", fontWeight = FontWeight.SemiBold)
                Text("Brug en af dem, hvis du mister telefonen. Hver kode virker én gang, og de vises kun nu.", color = NN.Muted, fontSize = 13.sp)
                Box(Modifier.fillMaxWidth().background(NN.Bg, RoundedCornerShape(12.dp)).padding(12.dp)) {
                    Text(codes.joinToString("\n"), fontFamily = FontFamily.Monospace, fontSize = 14.sp)
                }
                TextButton(onClick = {
                    clipboard.setText(AnnotatedString(codes.joinToString("\n")))
                    Toast.makeText(context, "Koderne er kopieret.", Toast.LENGTH_SHORT).show()
                }) { Text("Kopiér koder") }
                TextButton(onClick = { recovery = null }) { Text("Jeg har gemt dem") }
                return@Column
            }

            if (enabled) {
                PasswordField(password, { password = it }, "Adgangskode", done = true)
                ErrorText(error)
                ActionButton("Slå 2FA fra", busy, enabled = password.isNotEmpty(), danger = true) {
                    scope.launch {
                        busy = true; error = null
                        try {
                            app.api.post("/api/client/account/two-factor/disable", Api.body("password" to password))
                            password = ""
                            refreshProfile(app)
                            Toast.makeText(context, "Totrinsbekræftelse er slået fra.", Toast.LENGTH_SHORT).show()
                        } catch (e: Exception) { error = friendly(e) }
                        busy = false
                    }
                }
                return@Column
            }

            val s = setup
            if (s == null) {
                ErrorText(error)
                ActionButton("Slå 2FA til", busy) {
                    scope.launch {
                        busy = true; error = null
                        try {
                            val d = app.api.get("/api/client/account/two-factor").o("data")
                            setup = d.str("image_url_data") to d.str("secret")
                        } catch (e: Exception) { error = friendly(e) }
                        busy = false
                    }
                }
                return@Column
            }

            Text("1. Tilføj NordicNode i din godkendelses-app", fontWeight = FontWeight.SemiBold)
            val bitmap = remember(s.first) { runCatching { qr(s.first) }.getOrNull() }
            if (bitmap != null) {
                Image(
                    bitmap.asImageBitmap(), "QR-kode",
                    Modifier.size(200.dp).align(Alignment.CenterHorizontally).background(Color.White, RoundedCornerShape(12.dp)).padding(10.dp),
                )
            }
            Text("Scan koden fra en anden enhed, eller åbn den direkte på denne telefon.", color = NN.Muted, fontSize = 13.sp)
            TextButton(onClick = { runCatching { uri.openUri(s.first) }.onFailure { error = "Ingen godkendelses-app fundet. Indtast nøglen manuelt." } }) {
                Text("Åbn i godkendelses-app")
            }
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(s.second.chunked(4).joinToString(" "), fontFamily = FontFamily.Monospace, fontSize = 13.sp, modifier = Modifier.weight(1f))
                TextButton(onClick = {
                    clipboard.setText(AnnotatedString(s.second))
                    Toast.makeText(context, "Nøglen er kopieret.", Toast.LENGTH_SHORT).show()
                }) { Text("Kopiér") }
            }
            Text("2. Bekræft med koden fra appen", fontWeight = FontWeight.SemiBold)
            OutlinedTextField(
                value = code, onValueChange = { code = it.filter(Char::isDigit).take(6) }, label = { Text("6-cifret kode") },
                singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword, imeAction = ImeAction.Next),
                modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp),
            )
            PasswordField(password, { password = it }, "Adgangskode", done = true)
            ErrorText(error)
            ActionButton("Aktivér 2FA", busy, enabled = code.length == 6 && password.isNotEmpty()) {
                scope.launch {
                    busy = true; error = null
                    try {
                        val r = app.api.post("/api/client/account/two-factor", Api.body("code" to code, "password" to password))
                        recovery = r.o("attributes").a("tokens").map { it.toString().trim('"') }
                        setup = null; code = ""; password = ""
                        refreshProfile(app)
                    } catch (e: Exception) { error = friendly(e) }
                    busy = false
                }
            }
            TextButton(onClick = { setup = null; error = null }) { Text("Annullér") }
        }
    }
}

// ---------------------------------------------------------------- API keys & devices

@Composable
fun ApiKeysScreen(app: AppState, back: () -> Unit) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    val mine = app.session.token?.take(16)
    val loader = rememberLoader { app.api.get("/api/client/account/api-keys").a("data").map { it.attrs() } }
    var remove by remember { mutableStateOf<JsonObject?>(null) }

    Scaffold(containerColor = NN.Bg, topBar = { TopBar("API-nøgler og enheder", onBack = back) }) { padding ->
        LoadList(loader, padding) { keys ->
            item {
                Text(
                    "Hver enhed, der er logget ind i appen, og hver API-nøgle, du har oprettet, står her. Fjern dem, du ikke kender.",
                    color = NN.Muted, fontSize = 13.sp,
                )
            }
            if (keys.isEmpty()) item { EmptyState(Icons.Default.Key, "Ingen nøgler.") }
            items(keys, key = { it.str("identifier") }) { k ->
                val id = k.str("identifier")
                val description = k.s("description")?.ifBlank { null } ?: "API-nøgle"
                val isApp = description.startsWith("NordicNode Android")
                val thisDevice = id == mine
                Card {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        IconBadge(if (isApp) Icons.Default.PhoneAndroid else Icons.Default.Key, if (thisDevice) NN.Good else NN.Accent)
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(description.removePrefix("NordicNode Android – ").let { if (isApp && it == description) "Android-app" else it },
                                fontWeight = FontWeight.SemiBold, maxLines = 1)
                            Text(
                                if (isApp) "Android-app · $id" else id,
                                color = NN.Muted, fontSize = 12.sp, fontFamily = FontFamily.Monospace, maxLines = 1,
                            )
                            Text(
                                "Sidst brugt " + (k.s("last_used_at")?.let { dateTime(it) } ?: "aldrig") + " · oprettet " + dateTime(k.s("created_at")),
                                color = NN.Dim, fontSize = 12.sp,
                            )
                        }
                        if (thisDevice) Pill("Denne enhed", NN.Good)
                        else IconButton(onClick = { remove = k }) { Icon(Icons.Default.Delete, "Fjern", tint = NN.Bad) }
                    }
                }
            }
        }
    }
    remove?.let { k ->
        ConfirmDialog(
            "Fjern nøgle?", "Enheden eller programmet, der bruger nøglen, mister adgangen med det samme.", "Fjern", danger = true,
            onDismiss = { remove = null },
        ) {
            scope.launch {
                try {
                    app.api.delete("/api/client/account/api-keys/${k.str("identifier")}")
                    Toast.makeText(context, "Nøglen er fjernet.", Toast.LENGTH_SHORT).show()
                } catch (e: Exception) { Toast.makeText(context, friendly(e), Toast.LENGTH_LONG).show() }
                loader.reload(silent = true)
            }
        }
    }
}
