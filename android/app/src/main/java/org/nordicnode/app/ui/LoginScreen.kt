package org.nordicnode.app.ui

import android.os.Build
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Public
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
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
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.launch
import org.nordicnode.app.data.AppState
import org.nordicnode.app.data.Session
import org.nordicnode.app.data.bool
import org.nordicnode.app.data.o
import org.nordicnode.app.data.s
import org.nordicnode.app.ui.theme.NN

@Composable
fun LoginScreen(app: AppState) {
    val scope = rememberCoroutineScope()
    var url by remember { mutableStateOf(app.session.baseUrl) }
    var showUrl by remember { mutableStateOf(false) }
    var login by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var reveal by remember { mutableStateOf(false) }
    var ticket by remember { mutableStateOf<String?>(null) }
    var code by remember { mutableStateOf("") }
    var useRecovery by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf(app.signOutReason) }

    val device = remember { "${Build.MANUFACTURER} ${Build.MODEL}".trim() }
    var siteIssue by remember { mutableStateOf<String?>(null) }

    androidx.compose.runtime.LaunchedEffect(Unit) {
        if (!app.syncWebsite()) {
            siteIssue = runCatching { app.api.get("/api/mobile/app"); null }.exceptionOrNull()?.message
        }
    }

    fun finish(result: kotlinx.serialization.json.JsonObject) {
        val token = result.s("token")
        if (token != null) app.signIn(token, result.o("user"))
        else if (result.bool("requires_2fa")) { ticket = result.s("ticket"); code = "" }
        else error = "Uventet svar fra serveren."
    }

    fun submit() {
        if (busy) return
        error = null
        busy = true
        scope.launch {
            try {
                if (ticket == null) {
                    app.session.baseUrl = url
                    finish(app.api.login(login.trim(), password, device))
                    url = app.session.baseUrl
                    siteIssue = null
                } else {
                    finish(app.api.checkpoint(ticket!!, if (useRecovery) null else code.trim(), if (useRecovery) code.trim() else null))
                }
            } catch (e: Exception) {
                error = e.message
                if (e.message?.contains("udløbet") == true) ticket = null
            } finally {
                busy = false
            }
        }
    }

    Box(Modifier.fillMaxSize().systemBarsPadding().imePadding()) {
        Column(
            Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(24.dp),
            verticalArrangement = Arrangement.Center,
        ) {
            androidx.compose.foundation.Image(
                painter = androidx.compose.ui.res.painterResource(org.nordicnode.app.R.drawable.nn_logo),
                contentDescription = "NordicNode",
                modifier = Modifier.size(64.dp),
            )
            Spacer(Modifier.height(20.dp))
            Text(if (ticket == null) "Log ind på NordicNode" else "Totrinsbekræftelse", style = MaterialTheme.typography.headlineMedium)
            Spacer(Modifier.height(6.dp))
            Text(
                if (ticket == null) "Brug den samme konto som på hjemmesiden."
                else if (useRecovery) "Skriv en af dine gendannelseskoder." else "Skriv den 6-cifrede kode fra din godkendelses-app.",
                color = NN.Muted,
            )
            Spacer(Modifier.height(28.dp))

            if (ticket == null) {
                OutlinedTextField(
                    value = login, onValueChange = { login = it },
                    label = { Text("E-mail eller brugernavn") },
                    leadingIcon = { Icon(Icons.Default.Person, null) },
                    singleLine = true,
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next),
                    modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp),
                )
                Spacer(Modifier.height(12.dp))
                OutlinedTextField(
                    value = password, onValueChange = { password = it },
                    label = { Text("Adgangskode") },
                    leadingIcon = { Icon(Icons.Default.Lock, null) },
                    trailingIcon = {
                        IconButton(onClick = { reveal = !reveal }) {
                            Icon(if (reveal) Icons.Default.VisibilityOff else Icons.Default.Visibility, if (reveal) "Skjul" else "Vis")
                        }
                    },
                    visualTransformation = if (reveal) VisualTransformation.None else PasswordVisualTransformation(),
                    singleLine = true,
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
                    keyboardActions = KeyboardActions(onDone = { submit() }),
                    modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp),
                )
                if (showUrl) {
                    Spacer(Modifier.height(12.dp))
                    OutlinedTextField(
                        value = url, onValueChange = { url = it },
                        label = { Text("Hjemmeside") },
                        leadingIcon = { Icon(Icons.Default.Public, null) },
                        singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri),
                        modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp),
                    )
                }
            } else {
                OutlinedTextField(
                    value = code, onValueChange = { code = it.take(if (useRecovery) 64 else 6) },
                    label = { Text(if (useRecovery) "Gendannelseskode" else "Kode") },
                    singleLine = true,
                    keyboardOptions = KeyboardOptions(keyboardType = if (useRecovery) KeyboardType.Text else KeyboardType.NumberPassword, imeAction = ImeAction.Done),
                    keyboardActions = KeyboardActions(onDone = { submit() }),
                    textStyle = MaterialTheme.typography.titleLarge.copy(letterSpacing = 4.sp),
                    modifier = Modifier.fillMaxWidth(), shape = RoundedCornerShape(14.dp),
                )
            }

            val shown = error ?: siteIssue
            if (shown != null) {
                Spacer(Modifier.height(12.dp))
                Text(shown, color = if (error != null) NN.Bad else NN.Warn)
            }
            Spacer(Modifier.height(20.dp))
            Button(
                onClick = { submit() },
                enabled = !busy && (if (ticket == null) login.isNotBlank() && password.isNotEmpty() else code.isNotBlank()),
                modifier = Modifier.fillMaxWidth().height(52.dp),
                shape = RoundedCornerShape(14.dp),
            ) {
                if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp)
                else Text(if (ticket == null) "Log ind" else "Bekræft", fontSize = 16.sp)
            }
            Spacer(Modifier.height(8.dp))
            if (ticket == null) {
                TextButton(onClick = { showUrl = !showUrl }, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                    Text(if (showUrl) "Skjul avanceret" else "Anden hjemmeside end ${Session.DEFAULT_URL.removePrefix("https://")}?", color = NN.Muted)
                }
            } else {
                TextButton(onClick = { useRecovery = !useRecovery; code = "" }, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                    Text(if (useRecovery) "Brug koden fra appen i stedet" else "Brug en gendannelseskode", color = NN.Muted)
                }
                TextButton(onClick = { ticket = null; error = null }, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                    Text("Tilbage", color = NN.Muted)
                }
            }
        }
    }
}
