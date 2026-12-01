package org.nordicnode.app.ui.theme

import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
import org.nordicnode.app.data.AppJson
import org.nordicnode.app.data.obj
import org.nordicnode.app.data.s

/**
 * App colours. Backed by Compose state, so when the website's theme
 * (Admin -> Settings -> Temaer) changes, every screen recolours live.
 */
object NN {
    var Bg by mutableStateOf(Color(0xFF09090B))
        private set
    var Field by mutableStateOf(Color(0xFF0C0C0F))
        private set
    var Surface by mutableStateOf(Color(0xFF111114))
        private set
    var Line by mutableStateOf(Color(0xFF23232A))
        private set
    var Accent by mutableStateOf(Color(0xFFF97316))
        private set
    var OnAccent by mutableStateOf(Color(0xFF0B0B0D))
        private set
    var Good by mutableStateOf(Color(0xFF4ADE80))
        private set

    val Text = Color(0xFFFAFAFA)
    val Muted = Color(0xFFA1A1AA)
    val Dim = Color(0xFF71717A)
    val Warn = Color(0xFFFBBF24)
    val Bad = Color(0xFFF87171)
    val Info = Color(0xFF60A5FA)

    /** Applies the "theme" object from GET /api/mobile/app. Returns false if it was not valid. */
    fun apply(themeJson: String?): Boolean {
        val t = runCatching { AppJson.parseToJsonElement(themeJson ?: return false).obj() }.getOrNull() ?: return false
        val accent = parse(t.s("accent")) ?: return false
        Accent = accent
        OnAccent = parse(t.s("on_accent")) ?: OnAccent
        parse(t.s("background"))?.let { Bg = it }
        parse(t.s("surface"))?.let { Field = it }
        parse(t.s("card"))?.let { Surface = it }
        parse(t.s("border"))?.let { Line = it }
        parse(t.s("success"))?.let { Good = it }
        return true
    }

    private fun parse(hex: String?): Color? {
        val h = hex?.trim()?.removePrefix("#") ?: return null
        if (h.length != 6 || !h.all { it.isDigit() || it.lowercaseChar() in 'a'..'f' }) return null
        return Color(0xFF000000 or h.toLong(16))
    }
}

private val Type = Typography(
    headlineMedium = TextStyle(fontWeight = FontWeight.Bold, fontSize = 26.sp, letterSpacing = (-0.5).sp),
    titleLarge = TextStyle(fontWeight = FontWeight.SemiBold, fontSize = 20.sp, letterSpacing = (-0.3).sp),
    titleMedium = TextStyle(fontWeight = FontWeight.SemiBold, fontSize = 16.sp),
    bodyLarge = TextStyle(fontSize = 15.sp, lineHeight = 22.sp),
    bodyMedium = TextStyle(fontSize = 14.sp, lineHeight = 20.sp),
    labelSmall = TextStyle(fontWeight = FontWeight.SemiBold, fontSize = 11.sp, letterSpacing = 0.6.sp),
)

val Mono = FontFamily.Monospace

@Composable
fun NordicNodeTheme(content: @Composable () -> Unit) {
    val scheme = darkColorScheme(
        primary = NN.Accent,
        onPrimary = NN.OnAccent,
        primaryContainer = lerp(NN.Bg, NN.Accent, 0.25f),
        onPrimaryContainer = NN.Text,
        secondary = NN.Accent,
        onSecondary = NN.OnAccent,
        tertiary = NN.Accent,
        background = NN.Bg,
        onBackground = NN.Text,
        surface = NN.Bg,
        onSurface = NN.Text,
        surfaceVariant = NN.Surface,
        onSurfaceVariant = NN.Muted,
        surfaceContainerLowest = NN.Bg,
        surfaceContainerLow = NN.Surface,
        surfaceContainer = NN.Surface,
        surfaceContainerHigh = lerp(NN.Surface, Color.White, 0.04f),
        surfaceContainerHighest = lerp(NN.Surface, Color.White, 0.08f),
        outline = NN.Line,
        outlineVariant = NN.Line,
        error = NN.Bad,
        onError = Color(0xFF0B0B0D),
    )
    MaterialTheme(colorScheme = scheme, typography = Type) {
        CompositionLocalProvider(LocalContentColor provides NN.Text, content = content)
    }
}
