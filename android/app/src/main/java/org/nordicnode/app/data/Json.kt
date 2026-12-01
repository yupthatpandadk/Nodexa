package org.nordicnode.app.data

import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.doubleOrNull
import kotlinx.serialization.json.longOrNull

val AppJson = Json { ignoreUnknownKeys = true; isLenient = true; explicitNulls = false }

/** Small, forgiving accessors for API JSON (Pterodactyl + Nodexa). */
fun JsonElement?.obj(): JsonObject = this as? JsonObject ?: JsonObject(emptyMap())
fun JsonElement?.arr(): List<JsonElement> = (this as? JsonArray)?.toList() ?: emptyList()

fun JsonObject.o(key: String): JsonObject = this[key].obj()
fun JsonObject.a(key: String): List<JsonElement> = this[key].arr()

fun JsonObject.s(key: String): String? {
    val p = this[key] as? JsonPrimitive ?: return null
    if (p is JsonNull) return null
    return p.content
}
fun JsonObject.str(key: String, default: String = ""): String = s(key) ?: default
fun JsonObject.long(key: String): Long? = (this[key] as? JsonPrimitive)?.let { if (it is JsonNull) null else it.longOrNull ?: it.doubleOrNull?.toLong() }
fun JsonObject.int(key: String): Int? = long(key)?.toInt()
fun JsonObject.dbl(key: String): Double? = (this[key] as? JsonPrimitive)?.let { if (it is JsonNull) null else it.doubleOrNull }
fun JsonObject.bool(key: String): Boolean = (this[key] as? JsonPrimitive)?.let { if (it is JsonNull) null else it.booleanOrNull ?: (it.content == "1") } ?: false
fun JsonObject.has(key: String): Boolean = this[key] != null && this[key] !is JsonNull

/** Fractal item: { object, attributes } -> attributes. */
fun JsonElement.attrs(): JsonObject = obj().o("attributes")
