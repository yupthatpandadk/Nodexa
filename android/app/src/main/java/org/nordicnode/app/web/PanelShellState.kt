package org.nordicnode.app.web

import org.json.JSONObject

/** What the current page tells the app shell: a title and, on server pages, its sections. */
internal data class PanelShellState(
    val title: String = "",
    val subtitle: String = "",
    val sections: List<Section> = emptyList(),
) {
    data class Section(val label: String, val href: String, val active: Boolean)

    companion object {
        fun parse(json: String): PanelShellState? = runCatching {
            val data = JSONObject(json)
            val list = data.optJSONArray("sections")
            val sections = buildList {
                if (list != null) {
                    for (i in 0 until list.length()) {
                        val item = list.optJSONObject(i) ?: continue
                        val href = item.optString("href")
                        val label = item.optString("label").trim()
                        // Only same-site panel paths; never let a page hand the app another origin.
                        if (label.isNotEmpty() && href.startsWith("/server/")) {
                            add(Section(label.take(40), href, item.optBoolean("active")))
                        }
                    }
                }
            }
            PanelShellState(
                title = data.optString("title").trim().take(80),
                subtitle = data.optString("subtitle").trim().take(60),
                sections = sections,
            )
        }.getOrNull()
    }
}
