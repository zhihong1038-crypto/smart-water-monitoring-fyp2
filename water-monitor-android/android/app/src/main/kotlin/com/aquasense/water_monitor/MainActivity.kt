package com.aquasense.water_monitor

import android.content.Intent
import androidx.core.content.FileProvider
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.File

class MainActivity : FlutterActivity() {
    private val shareChannel = "com.aquasense.water_monitor/share"

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, shareChannel)
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "shareCsv" -> {
                        try {
                            val rawName = call.argument<String>("filename") ?: "water-report.csv"
                            val filename = rawName.replace(Regex("[^A-Za-z0-9._-]"), "_")
                            val mime = call.argument<String>("mime") ?: "text/csv"
                            val bytes = call.argument<ByteArray>("bytes")
                                ?: throw IllegalArgumentException("missing bytes")

                            val dir = File(cacheDir, "exports").apply { mkdirs() }
                            val file = File(dir, filename)
                            file.writeBytes(bytes)

                            val uri = FileProvider.getUriForFile(this, "$packageName.fileprovider", file)
                            val send = Intent(Intent.ACTION_SEND).apply {
                                type = mime
                                putExtra(Intent.EXTRA_STREAM, uri)
                                putExtra(Intent.EXTRA_SUBJECT, filename)
                                addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                            }
                            startActivity(Intent.createChooser(send, "Export CSV"))
                            result.success(file.absolutePath)
                        } catch (e: Exception) {
                            result.error("SHARE_FAILED", e.message ?: "Could not share the file", null)
                        }
                    }
                    else -> result.notImplemented()
                }
            }
    }
}
