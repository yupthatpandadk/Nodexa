package org.nordicnode.app.data

import java.text.NumberFormat
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

val DA: Locale = Locale.forLanguageTag("da-DK")

fun bytes(value: Long): String {
    if (value < 1024) return "$value B"
    val units = listOf("KiB", "MiB", "GiB", "TiB")
    var v = value.toDouble() / 1024
    var i = 0
    while (v >= 1024 && i < units.size - 1) { v /= 1024; i++ }
    return String.format(DA, if (v >= 100) "%.0f %s" else "%.1f %s", v, units[i])
}

fun mib(value: Long): String = if (value <= 0) "Ubegrænset" else bytes(value * 1024 * 1024)

fun money(amount: Double, currency: String = "DKK"): String {
    val nf = NumberFormat.getNumberInstance(DA).apply { minimumFractionDigits = 2; maximumFractionDigits = 2 }
    return nf.format(amount) + " " + (if (currency.equals("DKK", true)) "kr" else currency)
}

private val DATE = DateTimeFormatter.ofPattern("d. MMM yyyy", DA)
private val DATETIME = DateTimeFormatter.ofPattern("d. MMM yyyy 'kl.' HH:mm", DA)

private fun parse(iso: String?): OffsetDateTime? = try {
    if (iso.isNullOrBlank()) null else OffsetDateTime.parse(iso)
} catch (e: Exception) { null }

fun date(iso: String?): String = parse(iso)?.atZoneSameInstant(ZoneId.systemDefault())?.format(DATE) ?: "–"
fun dateTime(iso: String?): String = parse(iso)?.atZoneSameInstant(ZoneId.systemDefault())?.format(DATETIME) ?: "–"

fun uptime(ms: Long): String {
    if (ms <= 0) return "–"
    val s = ms / 1000
    val d = s / 86400; val h = (s % 86400) / 3600; val m = (s % 3600) / 60
    return when {
        d > 0 -> "${d}d ${h}t"
        h > 0 -> "${h}t ${m}m"
        else -> "${m}m ${s % 60}s"
    }
}

private val ANSI = Regex("\u001B\\[[;\\d?]*[A-Za-z]")
fun stripAnsi(text: String): String = ANSI.replace(text, "").replace("\r", "")

fun statusLabel(status: String): String = when (status) {
    "running" -> "Kører"
    "starting" -> "Starter"
    "stopping" -> "Stopper"
    "offline" -> "Stoppet"
    "open" -> "Åben"
    "customer_reply" -> "Afventer support"
    "waiting_customer" -> "Afventer dig"
    "answered" -> "Besvaret"
    "closed" -> "Lukket"
    "paid" -> "Betalt"
    "unpaid" -> "Ubetalt"
    "overdue" -> "Forfalden"
    "cancelled" -> "Annulleret"
    "refunded" -> "Refunderet"
    "active" -> "Aktiv"
    "suspended" -> "Suspenderet"
    "pending", "awaiting_payment" -> "Afventer betaling"
    "provisioning", "processing" -> "Oprettes"
    "low" -> "Lav"
    "normal" -> "Normal"
    "high" -> "Høj"
    "urgent" -> "Akut"
    else -> status.replace('_', ' ').replaceFirstChar { it.uppercase() }
}
