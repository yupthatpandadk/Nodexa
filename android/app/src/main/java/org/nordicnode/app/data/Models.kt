package org.nordicnode.app.data

import kotlinx.serialization.json.JsonObject

data class Profile(
    val id: Int,
    val username: String,
    val email: String,
    val name: String,
    val twoFactor: Boolean,
    val rootAdmin: Boolean,
    val admin: Boolean,
    val avatar: String,
    private val permissions: JsonObject,
    val pushUrl: String?,
    val pushTopic: String?,
) {
    fun can(area: String, action: String = "view"): Boolean = rootAdmin || permissions.o(area).bool(action)

    companion object {
        fun from(o: JsonObject) = Profile(
            id = o.int("id") ?: 0,
            username = o.str("username"),
            email = o.str("email"),
            name = o.str("name"),
            twoFactor = o.bool("two_factor"),
            rootAdmin = o.bool("root_admin"),
            admin = o.bool("admin"),
            avatar = o.str("avatar"),
            permissions = o.o("admin_permissions"),
            pushUrl = o.o("push").s("url"),
            pushTopic = o.o("push").s("topic"),
        )
    }
}

data class ClientServer(
    val identifier: String,
    val uuid: String,
    val name: String,
    val node: String,
    val description: String,
    val address: String?,
    val memoryMb: Long,
    val diskMb: Long,
    val cpu: Long,
    val status: String?,
    val suspended: Boolean,
    val installing: Boolean,
    val transferring: Boolean,
    val sftpHost: String,
    val sftpPort: Int,
) {
    companion object {
        fun from(a: JsonObject): ClientServer {
            val allocations = a.o("relationships").o("allocations").a("data").map { it.attrs() }
            val main = allocations.firstOrNull { it.bool("is_default") } ?: allocations.firstOrNull()
            val limits = a.o("limits")
            val sftp = a.o("sftp_details")
            return ClientServer(
                identifier = a.str("identifier"),
                uuid = a.str("uuid"),
                name = a.str("name"),
                node = a.str("node"),
                description = a.str("description"),
                address = main?.let { (it.s("ip_alias") ?: it.str("ip")) + ":" + (it.int("port") ?: 0) },
                memoryMb = limits.long("memory") ?: 0,
                diskMb = limits.long("disk") ?: 0,
                cpu = limits.long("cpu") ?: 0,
                status = a.s("status"),
                suspended = a.bool("is_suspended"),
                installing = a.bool("is_installing"),
                transferring = a.bool("is_transferring"),
                sftpHost = sftp.str("ip"),
                sftpPort = sftp.int("port") ?: 2022,
            )
        }
    }
}

data class Resources(
    val state: String,
    val memoryBytes: Long,
    val cpu: Double,
    val diskBytes: Long,
    val rxBytes: Long,
    val txBytes: Long,
    val uptimeMs: Long,
) {
    companion object {
        val EMPTY = Resources("offline", 0, 0.0, 0, 0, 0, 0)

        fun fromApi(a: JsonObject): Resources {
            val r = a.o("resources")
            return Resources(
                state = a.str("current_state", "offline"),
                memoryBytes = r.long("memory_bytes") ?: 0,
                cpu = r.dbl("cpu_absolute") ?: 0.0,
                diskBytes = r.long("disk_bytes") ?: 0,
                rxBytes = r.long("network_rx_bytes") ?: 0,
                txBytes = r.long("network_tx_bytes") ?: 0,
                uptimeMs = r.long("uptime") ?: 0,
            )
        }

        /** Websocket "stats" event payload. */
        fun fromSocket(o: JsonObject, previous: Resources) = Resources(
            state = o.s("state") ?: previous.state,
            memoryBytes = o.long("memory_bytes") ?: previous.memoryBytes,
            cpu = o.dbl("cpu_absolute") ?: previous.cpu,
            diskBytes = o.long("disk_bytes") ?: previous.diskBytes,
            rxBytes = o.o("network").long("rx_bytes") ?: previous.rxBytes,
            txBytes = o.o("network").long("tx_bytes") ?: previous.txBytes,
            uptimeMs = o.long("uptime") ?: previous.uptimeMs,
        )
    }
}

data class FileEntry(val name: String, val isFile: Boolean, val size: Long, val modified: String, val mime: String) {
    val isText: Boolean get() = isFile && (mime.startsWith("text/") || mime.contains("json") || mime.contains("xml") ||
        mime.contains("yaml") || mime.contains("javascript") || mime == "inode/x-empty" ||
        name.substringAfterLast('.', "").lowercase() in TEXT_EXT)

    companion object {
        private val TEXT_EXT = setOf("txt", "log", "cfg", "conf", "properties", "yml", "yaml", "json", "toml", "ini", "lua", "js", "ts", "sh", "env", "md", "xml", "html", "css", "sk", "php", "py", "mcmeta")

        fun from(a: JsonObject) = FileEntry(
            name = a.str("name"),
            isFile = a.bool("is_file"),
            size = a.long("size") ?: 0,
            modified = a.str("modified_at"),
            mime = a.str("mimetype"),
        )
    }
}
