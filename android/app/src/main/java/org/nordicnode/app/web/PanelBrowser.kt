package org.nordicnode.app.web

import android.annotation.SuppressLint
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Message
import android.webkit.CookieManager
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.webkit.WebViewCompat
import androidx.webkit.WebViewFeature
import okhttp3.HttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull

@SuppressLint("SetJavaScriptEnabled", "ViewConstructor")
internal class PanelBrowser(
    context: Context,
    private val site: PanelSite,
    private val openExternal: (Uri) -> Unit,
    private val pickFiles: (Intent) -> Boolean,
    private val download: (PanelDownload) -> Unit,
    private val onLocation: (HttpUrl) -> Unit,
    private val onFinished: () -> Unit,
    private val onLoading: (Int) -> Unit,
    private val onError: (String) -> Unit,
    private val onShell: (PanelShellState) -> Unit = {},
) : WebView(context) {
    private var fileCallback: ValueCallback<Array<Uri>>? = null
    private var popup: WebView? = null
    private var lastCheckedUrl: String? = null
    private var area: PanelArea? = null

    init {
        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        settings.useWideViewPort = true
        // The pages are laid out for phones in the app, so pinch zoom only gets in the way.
        settings.setSupportZoom(false)
        settings.builtInZoomControls = false
        settings.displayZoomControls = false
        settings.textZoom = 100
        isVerticalScrollBarEnabled = false
        settings.setSupportMultipleWindows(true)
        settings.allowFileAccess = false
        settings.allowContentAccess = false
        settings.mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
        settings.userAgentString += " NodexaAndroid/1.6.1"
        CookieManager.getInstance().setAcceptThirdPartyCookies(this, false)

        val appScript = context.assets.open("panel.js").bufferedReader().use { it.readText() }
        val allowedOrigins = setOf(site.origin.toString().trimEnd('/'))
        if (WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) {
            WebViewCompat.addWebMessageListener(this, "NodexaDownload", allowedOrigins) { _, message, _, mainFrame, _ ->
                if (mainFrame) {
                    val file = PanelDownload.fromWebMessage(message.data.orEmpty())
                    if (file == null) onError("Filen kunne ikke hentes i appen.") else download(file)
                }
            }
        }
        if (WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) {
            WebViewCompat.addWebMessageListener(this, "NodexaShell", allowedOrigins) { _, message, _, mainFrame, _ ->
                if (mainFrame) PanelShellState.parse(message.data.orEmpty())?.let(onShell)
            }
        }
        val documentScript = if (WebViewFeature.isFeatureSupported(WebViewFeature.DOCUMENT_START_SCRIPT)) {
            WebViewCompat.addDocumentStartJavaScript(this, appScript, allowedOrigins)
            true
        } else {
            false
        }

        webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean =
                request.isForMainFrame && route(request.url, request.hasGesture())

            override fun onPageStarted(view: WebView, url: String, favicon: android.graphics.Bitmap?) {
                val location = url.toHttpUrlOrNull() ?: return
                if (!site.owns(location) && !site.isProvider(location) && !isPanelDownload(location)) {
                    view.stopLoading()
                    onLoading(100)
                    onError("Omdirigeringen blev afvist. Kontrollér Nodexa-adressen.")
                }
            }

            override fun doUpdateVisitedHistory(view: WebView, url: String, isReload: Boolean) {
                val location = url.toHttpUrlOrNull() ?: return
                area = site.area(location)
                if (site.area(location) != null || site.isAuth(location)) onLocation(location)
            }

            override fun onPageFinished(view: WebView, url: String) {
                val location = url.toHttpUrlOrNull() ?: return
                if (site.area(location) != null || site.isAuth(location)) {
                    lastCheckedUrl = null
                    CookieManager.getInstance().flush()
                    if (!documentScript) view.evaluateJavascript(appScript, null)
                    onLocation(location)
                    onFinished()
                } else if (site.owns(location) && lastCheckedUrl != url) {
                    // A POST response or an older login/logout redirect can bypass
                    // shouldOverrideUrlLoading. Keep the storefront outside the app.
                    lastCheckedUrl = url
                    open(PanelArea.CLIENT.path)
                }
            }

            override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
                if (request.isForMainFrame) onError("Kunne ikke åbne siden. Kontrollér forbindelsen og prøv igen.")
            }
        }

        webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView, newProgress: Int) = onLoading(newProgress)

            override fun onShowFileChooser(
                webView: WebView,
                callback: ValueCallback<Array<Uri>>,
                params: FileChooserParams,
            ): Boolean {
                finishFilePicker(null)
                fileCallback = callback
                if (!runCatching { pickFiles(params.createIntent()) }.getOrDefault(false)) finishFilePicker(null)
                return true
            }

            override fun onCreateWindow(view: WebView, dialog: Boolean, gesture: Boolean, result: Message): Boolean {
                if (!gesture) return false
                popup?.destroy()
                val child = WebView(context)
                popup = child
                child.webViewClient = object : WebViewClient() {
                    override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                        if (request.isForMainFrame) {
                            val uri = request.url
                            post {
                                if (popup === child) {
                                    popup = null
                                    child.destroy()
                                    if (!route(uri, true, newWindow = true)) loadUrl(uri.toString())
                                }
                            }
                        }
                        return true
                    }
                }
                (result.obj as WebViewTransport).webView = child
                result.sendToTarget()
                return true
            }
        }

        setDownloadListener { address, userAgent, disposition, mime, _ ->
            val url = address.toHttpUrlOrNull()
            if (url != null && url.isHttps && url.username.isEmpty() && url.password.isEmpty()) {
                download(PanelDownload(URLUtil.guessFileName(address, disposition, mime), url = url, userAgent = userAgent))
            }
        }
    }

    fun open(path: String) {
        val url = site.url(path)
        if (site.area(url) != null || site.isAuth(url)) loadUrl(url.toString())
    }

    /** Navigates inside the panel's single-page app when possible, otherwise loads the page. */
    fun navigate(path: String) {
        evaluateJavascript("window.nodexaGo ? window.nodexaGo(${org.json.JSONObject.quote(path)}) : false") { result ->
            if (result != "true") open(path)
        }
    }

    fun finishFilePicker(selection: Array<Uri>?) {
        val callback = fileCallback
        fileCallback = null
        callback?.onReceiveValue(selection)
    }

    fun release() {
        finishFilePicker(null)
        popup?.destroy()
        popup = null
        stopLoading()
        destroy()
    }

    private fun route(uri: Uri, gesture: Boolean, newWindow: Boolean = false): Boolean {
        val url = uri.toString().toHttpUrlOrNull()
        if (url != null) {
            if (site.area(url) != null || site.isAuth(url) || site.isProvider(url) || isPanelDownload(url)) return false
            if (site.owns(url) && url.encodedPath == "/" && !newWindow && url.query == null) {
                post { open(PanelArea.CLIENT.path) }
                return true
            }
            if (gesture && url.username.isEmpty() && url.password.isEmpty()) openExternal(uri)
            else onError("Siden er uden for den valgte Nodexa-installation.")
        } else if (gesture && uri.scheme in setOf("mailto", "tel", "sftp")) {
            openExternal(uri)
        }
        return true
    }

    private fun isPanelDownload(url: HttpUrl): Boolean = area == PanelArea.CONTROL && site.isServerDownload(url)
}
