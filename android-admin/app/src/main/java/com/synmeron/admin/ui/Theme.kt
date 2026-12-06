package com.synmeron.admin.ui

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

// Existing SYNMERON experience/src/tokens.ts palette, not invented logo artwork.
private val Dark = darkColorScheme(
    primary = Color(0xFF00DCC0), onPrimary = Color(0xFF071426),
    background = Color(0xFF020B19), onBackground = Color(0xFFF7F9FC),
    surface = Color(0xFF071426), onSurface = Color(0xFFF7F9FC),
    surfaceVariant = Color(0xFF102238), onSurfaceVariant = Color(0xFFADC1D5),
    outline = Color(0xFF607A94), secondary = Color(0xFF80E6B3)
)
private val Light = lightColorScheme(
    primary = Color(0xFF00675A), onPrimary = Color.White,
    background = Color(0xFFF1F5F9), onBackground = Color(0xFF071426),
    surface = Color.White, onSurface = Color(0xFF071426),
    surfaceVariant = Color(0xFFE8EFF5), onSurfaceVariant = Color(0xFF405A72),
    outline = Color(0xFF647D94), secondary = Color(0xFF17663D)
)
@Composable fun SynmeronTheme(dark: Boolean, content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = if (dark) Dark else Light, content = content)
}
