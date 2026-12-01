package org.nordicnode.app.ui.theme

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp

object NN {
    val Bg = Color(0xFF09090B)
    val Surface = Color(0xFF111114)
    val Field = Color(0xFF0C0C0F)
    val Line = Color(0xFF23232A)
    val Text = Color(0xFFFAFAFA)
    val Muted = Color(0xFFA1A1AA)
    val Dim = Color(0xFF71717A)
    val Accent = Color(0xFFF97316)
    val Good = Color(0xFF4ADE80)
    val Warn = Color(0xFFFBBF24)
    val Bad = Color(0xFFF87171)
    val Info = Color(0xFF60A5FA)
}

private val Scheme = darkColorScheme(
    primary = NN.Accent,
    onPrimary = Color(0xFF0B0B0D),
    primaryContainer = Color(0xFF3A1E0A),
    onPrimaryContainer = Color(0xFFFFD8BF),
    secondary = NN.Accent,
    onSecondary = Color(0xFF0B0B0D),
    background = NN.Bg,
    onBackground = NN.Text,
    surface = NN.Bg,
    onSurface = NN.Text,
    surfaceVariant = NN.Surface,
    onSurfaceVariant = NN.Muted,
    surfaceContainer = NN.Surface,
    surfaceContainerLow = NN.Surface,
    surfaceContainerHigh = Color(0xFF18181C),
    surfaceContainerHighest = Color(0xFF1F1F24),
    outline = NN.Line,
    outlineVariant = NN.Line,
    error = NN.Bad,
    onError = Color(0xFF0B0B0D),
)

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
    MaterialTheme(colorScheme = Scheme, typography = Type, content = content)
}
