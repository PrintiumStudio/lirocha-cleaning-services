package com.lirocha.cleaningservices

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp

@Composable
fun LoginScreen(onGuest: () -> Unit, onDemoSignIn: () -> Unit) {
 // The preview never sends, saves or restores credentials, even across rotation.
 var code by remember { mutableStateOf("") }
 var showCode by remember { mutableStateOf(false) }
 var help by remember { mutableStateOf(false) }
 var rejected by remember { mutableStateOf(false) }
 val isDemo = DemoLoginPolicy.enabled
 val shape = RoundedCornerShape(16.dp)
 val toggleLabel = stringResource(if (showCode) R.string.login_hide else R.string.login_show)
 Image(
  painter = painterResource(R.drawable.home_hero), contentDescription = null,
  contentScale = ContentScale.Crop,
  modifier = Modifier.fillMaxWidth().height(148.dp).clip(shape).testTag("login-photo")
 )
 Surface(color = MaterialTheme.colorScheme.primaryContainer, shape = RoundedCornerShape(12.dp)) {
  val tint = MaterialTheme.colorScheme.onPrimaryContainer
  Canvas(Modifier.padding(10.dp).size(22.dp)) {
   val u = size.minDimension / 24f
   fun p(x: Int, y: Int) = Offset(x*u,y*u)
   fun l(a: Int,b: Int,c: Int,d: Int) =
    drawLine(tint,p(a,b),p(c,d),1.8f*u,cap = StrokeCap.Round)
   drawCircle(tint,4f*u,p(7,10),style = Stroke(1.8f*u))
   l(11,10,22,10); l(17,10,17,15); l(21,10,21,14)
  }
 }
 Text(stringResource(R.string.login_title), style = MaterialTheme.typography.headlineMedium,
  fontWeight = FontWeight.Bold)
 Text(stringResource(if (isDemo) R.string.demo_login_intro else R.string.login_intro), color = MaterialTheme.colorScheme.onSurfaceVariant)
 OutlinedTextField(
  value = code, onValueChange = { code = it.take(64); rejected = false }, singleLine = true,
  isError = rejected,
  label = { Text(stringResource(R.string.login_code)) },
  placeholder = { Text(stringResource(R.string.login_placeholder)) },
  keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
  visualTransformation = if (showCode) VisualTransformation.None else PasswordVisualTransformation(),
  shape = shape,
  trailingIcon = {
   IconButton(onClick = { showCode = !showCode },
    modifier = Modifier.testTag("toggle-code").semantics { contentDescription = toggleLabel }) {
    val tint = MaterialTheme.colorScheme.onSurfaceVariant
    Canvas(Modifier.size(22.dp)) {
     val u = size.minDimension / 24f
     drawOval(tint, topLeft = Offset(2*u,6*u), size = Size(20*u,12*u), style = Stroke(1.8f*u))
     drawCircle(tint,3*u,Offset(12*u,12*u),style = Stroke(1.8f*u))
     if (showCode) drawLine(tint,Offset(4*u,3*u),Offset(20*u,21*u),1.8f*u)
    }
   }
  },
  modifier = Modifier.fillMaxWidth().testTag("login-code")
 )
 if (rejected) Text(stringResource(R.string.demo_login_invalid),
  color = MaterialTheme.colorScheme.error,
  modifier = Modifier.testTag("demo-login-error").semantics { liveRegion = LiveRegionMode.Polite })
 Text(stringResource(if (isDemo) R.string.demo_login_notice else R.string.login_lab_notice), modifier = Modifier.testTag("login-lab-notice"),
  color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.bodySmall)
 Button(onClick = {
  if (isDemo && DemoLoginPolicy.accepts(code)) {
   code = ""
   showCode = false
   onDemoSignIn()
  } else if (isDemo) {
   rejected = true
  }
 }, enabled = isDemo && code.isNotBlank(), shape = shape,
  colors = ButtonDefaults.buttonColors(
   disabledContainerColor = MaterialTheme.colorScheme.primaryContainer,
   disabledContentColor = MaterialTheme.colorScheme.onPrimaryContainer
  ),
  modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp).testTag("submit-login")) {
  Text(stringResource(R.string.login_sign_in), fontWeight = FontWeight.Bold)
 }
 OutlinedButton(onClick = onGuest, shape = shape,
  modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp).testTag("continue-guest")) {
  Text(stringResource(R.string.login_guest), color = MaterialTheme.colorScheme.onSurface)
 }
 Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
  TextButton(onClick = { help = !help }) {
   Text(stringResource(R.string.login_help), color = MaterialTheme.colorScheme.primary)
  }
 }
 if (help) Text(stringResource(if (isDemo) R.string.demo_login_help else R.string.login_help_detail), color = MaterialTheme.colorScheme.onSurfaceVariant)
}
