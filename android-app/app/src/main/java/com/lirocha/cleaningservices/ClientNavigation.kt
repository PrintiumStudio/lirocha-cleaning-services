package com.lirocha.cleaningservices

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.lirocha.cleaningservices.data.City
import com.lirocha.cleaningservices.data.Draft
import com.lirocha.cleaningservices.data.Service

private val cardShape = RoundedCornerShape(16.dp)
private val navy = Color(0xFF071426)

@Composable
fun ClientNavigation(
 services: List<Service>, cities: List<City>, draft: Draft?, error: Boolean,
 saving: Boolean, draftError: Boolean, refresh: () -> Unit,
 save: (String, String, () -> Unit) -> Unit, clear: () -> Unit, notify: () -> Unit
) {
 var route by rememberSaveable { mutableStateOf("home") }
 // Demo identity is never persisted or restored; the catalog and Room draft remain independent.
 var demoSession by remember { mutableStateOf(false) }
 var origin by rememberSaveable { mutableStateOf("home") }
 var selected by rememberSaveable { mutableStateOf("") }
 var city by rememberSaveable { mutableStateOf("") }
 val service = services.firstOrNull { it.title == selected }
 fun back() {
  route = when (route) {
   "service" -> origin
   "review" -> "service"
   "login" -> "account"
   else -> "home"
  }
 }
 BackHandler(route != "home") { back() }
 val primaryRoutes = listOf("home", "services", "visits", "account")
 Scaffold(
  modifier = if (route == "login") Modifier.imePadding() else Modifier,
  containerColor = MaterialTheme.colorScheme.background,
  topBar = {
   Row(
    Modifier.fillMaxWidth().statusBarsPadding().heightIn(min = 64.dp).padding(horizontal = 16.dp),
    verticalAlignment = Alignment.CenterVertically
   ) {
    if (route !in primaryRoutes) {
     val backLabel = stringResource(R.string.back_label)
     IconButton(onClick = { back() }, modifier = Modifier.testTag("back").semantics { contentDescription = backLabel }) {
      NavIcon("back", MaterialTheme.colorScheme.onSurface)
     }
    }
    Column(Modifier.weight(1f).padding(vertical = 6.dp)) {
     Text(stringResource(R.string.brand_name), style = MaterialTheme.typography.headlineSmall,
      color = MaterialTheme.colorScheme.onSurface, fontWeight = FontWeight.Bold)
     Text(stringResource(R.string.brand_subtitle), style = MaterialTheme.typography.labelSmall,
      color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
    if (route != "login") {
     val accountLabel = stringResource(R.string.tab_account)
     IconButton(onClick = { route = "account" }, modifier = Modifier.semantics { contentDescription = accountLabel }) {
      NavIcon("account", MaterialTheme.colorScheme.onSurfaceVariant)
     }
    }
   }
  },
  bottomBar = {
   if (route != "login") NavigationBar(containerColor = MaterialTheme.colorScheme.surface) {
    val selectedTab = if (route in primaryRoutes) route else if (route == "saved") "home" else "services"
    primaryRoutes.zip(listOf(R.string.tab_home, R.string.tab_services, R.string.tab_visits, R.string.tab_account))
     .forEach { (tab, label) ->
      val active = tab == selectedTab
      NavigationBarItem(
       selected = active, onClick = { route = tab }, modifier = Modifier.testTag("tab-$tab"),
       icon = { NavIcon(tab, if (active) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant) },
       label = { Text(stringResource(label), maxLines = 1) },
       colors = NavigationBarItemDefaults.colors(
        selectedTextColor = MaterialTheme.colorScheme.primary,
        unselectedTextColor = MaterialTheme.colorScheme.onSurfaceVariant,
        indicatorColor = MaterialTheme.colorScheme.primaryContainer
       )
      )
     }
   }
  }
 ) { inset ->
  key(route) {
   Box(Modifier.fillMaxSize().padding(inset), contentAlignment = Alignment.TopCenter) {
    Column(
     Modifier.widthIn(max = 620.dp).fillMaxWidth().verticalScroll(rememberScrollState())
      .testTag("screen-$route").padding(start = 16.dp, end = 16.dp, top = 10.dp, bottom = 20.dp),
     verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
     if (draftError) Text(stringResource(R.string.draft_error), color = MaterialTheme.colorScheme.error,
      modifier = Modifier.semantics { liveRegion = LiveRegionMode.Polite })
     when (route) {
      "home", "services" -> {
       if (route == "home") Hero(R.drawable.home_hero, title = stringResource(R.string.home_hero), house = true)
       Text(stringResource(R.string.choose_service), style = MaterialTheme.typography.headlineSmall,
        fontWeight = FontWeight.SemiBold)
       if (error || services.isEmpty()) {
        Text(stringResource(if (error) R.string.catalog_error else R.string.catalog_empty))
        OutlinedButton(onClick = refresh) { Text(stringResource(R.string.catalog_refresh)) }
       }
       services.chunked(2).forEach { pair ->
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
         pair.forEach { entry ->
          ServiceTile(entry, Modifier.weight(1f)) {
           origin = route
           selected = entry.title
           city = ""
           route = "service"
          }
         }
         if (pair.size == 1) Spacer(Modifier.weight(1f))
        }
       }
       if (draft != null) OutlinedButton(onClick = { route = "saved" }) {
        Text(stringResource(R.string.view_local_draft))
       }
      }
      "service" -> {
       if (service == null) {
        Text(stringResource(R.string.catalog_empty))
        OutlinedButton(onClick = refresh) { Text(stringResource(R.string.catalog_refresh)) }
       } else {
        Title(serviceLabel(service.title))
        if (service.title == "Airbnb Cleaning") Hero(R.drawable.airbnb_hero)
        Text(stringResource(R.string.service_details), style = MaterialTheme.typography.titleMedium,
         fontWeight = FontWeight.Bold)
        Text(service.description, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(stringResource(R.string.choose_city), style = MaterialTheme.typography.titleMedium,
         fontWeight = FontWeight.Bold)
        var open by remember { mutableStateOf(false) }
        Box {
         OutlinedButton(
          onClick = { open = true }, enabled = cities.isNotEmpty(),
          shape = RoundedCornerShape(12.dp),
          border = androidx.compose.foundation.BorderStroke(1.dp, MaterialTheme.colorScheme.outline),
          modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp).testTag("city-picker")
         ) {
          Text(if (city.isEmpty()) stringResource(R.string.select_city) else city,
           color = MaterialTheme.colorScheme.onSurface, modifier = Modifier.weight(1f))
          Text("⌄", color = MaterialTheme.colorScheme.onSurfaceVariant)
         }
         DropdownMenu(expanded = open, onDismissRequest = { open = false }) {
          cities.forEach { option ->
           DropdownMenuItem(text = { Text(option.name) }, onClick = { city = option.name; open = false },
            modifier = Modifier.testTag("city-${option.name}"))
          }
         }
        }
        Primary(R.string.continue_label, "continue", cities.any { it.name == city }) { route = "review" }
       }
      }
      "review" -> {
       Title(stringResource(R.string.review_selection))
       Summary(selected, city)
       Text(stringResource(R.string.review_local), color = MaterialTheme.colorScheme.onSurfaceVariant)
       Primary(R.string.save_draft, "save-draft", !saving && service != null && cities.any { it.name == city }) {
        save(city, selected) { if (route == "review") route = "saved" }
       }
      }
      "saved" -> {
       Title(stringResource(R.string.draft_title))
       if (draft != null) {
        Summary(draft.service, draft.city)
        Surface(color = MaterialTheme.colorScheme.primaryContainer, shape = cardShape,
         modifier = Modifier.fillMaxWidth().testTag("saved-draft").semantics { liveRegion = LiveRegionMode.Polite }) {
         Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
          Text(stringResource(R.string.saved_draft), fontWeight = FontWeight.Bold,
           color = MaterialTheme.colorScheme.onPrimaryContainer)
          Text(stringResource(R.string.draft_local_only), color = MaterialTheme.colorScheme.onPrimaryContainer)
         }
        }
        Primary(R.string.back_home, "back-home") { route = "home" }
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
         TextButton(onClick = notify, enabled = !saving) { Text(stringResource(R.string.draft_notify)) }
         TextButton(onClick = clear, enabled = !saving) { Text(stringResource(R.string.draft_delete)) }
        }
       } else {
        Text(stringResource(if (saving) R.string.saving_draft else R.string.no_local_draft))
        Primary(R.string.back_home, "back-home") { route = "home" }
       }
      }
      "login" -> LoginScreen(
       onGuest = { route = "home" },
       onDemoSignIn = {
        if (DemoLoginPolicy.enabled) { demoSession = true; route = "account" }
       }
      )
      "visits", "account" -> {
       val visits = route == "visits"
       Title(stringResource(if (visits) R.string.tab_visits else R.string.tab_account))
       if (!visits && demoSession && DemoLoginPolicy.enabled) {
        Text(stringResource(R.string.demo_account_name), modifier = Modifier.testTag("demo-account"),
         fontWeight = FontWeight.Bold)
        Text(stringResource(R.string.demo_account_notice), color = MaterialTheme.colorScheme.onSurfaceVariant)
        OutlinedButton(onClick = { demoSession = false }, modifier = Modifier.testTag("demo-sign-out")) {
         Text(stringResource(R.string.demo_sign_out))
        }
       } else {
        Text(stringResource(when {
         visits -> R.string.visits_disabled
         DemoLoginPolicy.enabled -> R.string.demo_account_available
         else -> R.string.account_disabled
        }), color = MaterialTheme.colorScheme.onSurfaceVariant)
        if (!visits) Primary(R.string.login_sign_in, "open-sign-in") { route = "login" }
       }
       if (draft != null) OutlinedButton(onClick = { route = "saved" }) {
        Text(stringResource(R.string.view_local_draft))
       }
      }
     }
    }
   }
  }
 }
}

@Composable
private fun Title(value: String) {
 Text(value, style = MaterialTheme.typography.headlineMedium,
  color = MaterialTheme.colorScheme.onSurface, fontWeight = FontWeight.Bold)
}

@Composable
private fun Hero(asset: Int, title: String? = null, house: Boolean = false) {
 val shape = RoundedCornerShape(18.dp)
 Box(Modifier.fillMaxWidth().height(if (house) 174.dp else 192.dp).clip(shape)
  .background(navy).testTag(if (house) "home-photo" else "airbnb-photo")) {
  Image(
   painter = painterResource(asset), contentDescription = null, contentScale = ContentScale.Crop,
   modifier = if (house) Modifier.fillMaxHeight().fillMaxWidth(.65f).align(Alignment.CenterEnd)
    else Modifier.fillMaxSize()
  )
  if (title != null) {
   Box(Modifier.fillMaxSize().background(Brush.horizontalGradient(listOf(navy, navy.copy(alpha = .62f), Color.Transparent))))
   Text(title, color = Color.White, style = MaterialTheme.typography.headlineMedium,
    fontWeight = FontWeight.Bold, modifier = Modifier.align(Alignment.BottomStart).padding(16.dp))
  }
 }
}

@Composable
private fun ServiceTile(entry: Service, modifier: Modifier, onClick: () -> Unit) {
 Row(
  modifier.heightIn(min = 82.dp).clip(cardShape).background(MaterialTheme.colorScheme.surface)
   .border(1.dp, MaterialTheme.colorScheme.outlineVariant, cardShape)
   .testTag("service-${entry.position}").clickable(role = Role.Button, onClick = onClick)
   .padding(10.dp),
  horizontalArrangement = Arrangement.spacedBy(9.dp), verticalAlignment = Alignment.CenterVertically
 ) {
  ServiceIcon(entry.title, MaterialTheme.colorScheme.onSurfaceVariant)
  Text(serviceLabel(entry.title), modifier = Modifier.weight(1f),
   style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
 }
}

@Composable
private fun Summary(service: String, city: String) {
 Column(
  Modifier.fillMaxWidth().clip(cardShape).background(MaterialTheme.colorScheme.surface)
   .border(1.dp, MaterialTheme.colorScheme.outlineVariant, cardShape).padding(16.dp),
  verticalArrangement = Arrangement.spacedBy(12.dp)
 ) {
  Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
   ServiceIcon(service, MaterialTheme.colorScheme.onSurfaceVariant)
   Text(serviceLabel(service), modifier = Modifier.testTag("summary-service"), fontWeight = FontWeight.SemiBold)
  }
  HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
  Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
   NavIcon("pin", MaterialTheme.colorScheme.onSurfaceVariant)
   Text(city, modifier = Modifier.testTag("summary-city"))
  }
 }
}

@Composable
private fun Primary(label: Int, tag: String, enabled: Boolean = true, action: () -> Unit) {
 Button(onClick = action, enabled = enabled, shape = RoundedCornerShape(12.dp),
  modifier = Modifier.fillMaxWidth().heightIn(min = 48.dp).testTag(tag)) {
  Text(stringResource(label), fontWeight = FontWeight.Bold)
 }
}

@Composable
private fun serviceLabel(title: String): String = when (title) {
 "Residential Cleaning" -> stringResource(R.string.service_house)
 "Commercial Cleaning" -> stringResource(R.string.service_commercial)
 "Airbnb Cleaning" -> stringResource(R.string.service_airbnb)
 "Deep Cleaning" -> stringResource(R.string.service_deep)
 "Move In / Move Out" -> stringResource(R.string.service_move)
 "Post-Construction Cleaning" -> stringResource(R.string.service_post)
 else -> title
}

@Composable
private fun NavIcon(type: String, tint: Color) {
 Canvas(Modifier.size(24.dp)) {
  val u = size.minDimension / 24f
  fun p(x: Int,y: Int) = Offset(x * u,y * u)
  fun l(x: Int,y: Int,a: Int,b: Int) = drawLine(tint,p(x,y),p(a,b),strokeWidth = 1.7f*u,cap = StrokeCap.Round)
  fun circle(x: Int,y: Int,r: Float) = drawCircle(tint,r*u,p(x,y),style = Stroke(1.7f*u))
  when(type) {
   "home" -> { l(3,10,12,3); l(12,3,21,10); l(5,9,5,20); l(19,9,19,20); l(5,20,19,20) }
   "services" -> { l(3,8,12,4); l(12,4,21,8); l(21,8,12,12); l(12,12,3,8); l(3,13,12,17); l(12,17,21,13); l(3,17,12,21); l(12,21,21,17) }
   "visits" -> { drawRect(tint,topLeft=p(4,6),size=Size(16*u,14*u),style=Stroke(1.7f*u)); l(4,10,20,10); l(8,4,8,8); l(16,4,16,8) }
   "account" -> { circle(12,7,3.5f); drawArc(tint,180f,180f,false,topLeft=p(5,13),size=Size(14*u,10*u),style=Stroke(1.7f*u)); l(5,18,19,18) }
   "pin" -> { circle(12,9,6f); circle(12,9,1.5f); l(7,13,12,21); l(17,13,12,21) }
   else -> { l(15,5,8,12); l(8,12,15,19) }
  }
 }
}
@Composable
private fun ServiceIcon(title: String, tint: Color) {
 Canvas(Modifier.size(25.dp)) {
  val u = size.minDimension / 24f
  fun point(x: Int, y: Int) = Offset(x * u, y * u)
  fun line(x1: Int, y1: Int, x2: Int, y2: Int) =
   drawLine(tint, point(x1, y1), point(x2, y2), strokeWidth = 1.8f * u, cap = StrokeCap.Round)
  fun frame(x: Int, y: Int, w: Int, h: Int) =
   drawRect(tint, topLeft = point(x, y), size = Size(w * u, h * u), style = Stroke(1.8f * u))
  when (title) {
   "Residential Cleaning" -> {
    line(3, 10, 12, 3); line(12, 3, 21, 10)
    line(5, 9, 5, 21); line(19, 9, 19, 21); line(5, 21, 19, 21)
    frame(10, 14, 4, 7)
   }
   "Commercial Cleaning" -> {
    frame(5, 3, 14, 18)
    for (y in listOf(7, 11, 15)) {
     line(8, y, 10, y); line(14, y, 16, y)
    }
   }
   "Airbnb Cleaning" -> {
    drawCircle(tint, radius = 4 * u, center = point(8, 8), style = Stroke(1.8f * u))
    line(11, 11, 21, 21); line(16, 16, 19, 13); line(18, 18, 21, 15)
   }
   "Deep Cleaning" -> {
    line(11, 3, 11, 19); line(3, 11, 19, 11)
    line(7, 7, 15, 15); line(7, 15, 15, 7)
    line(20, 2, 20, 8); line(17, 5, 23, 5)
   }
   "Post-Construction Cleaning" -> {
    drawArc(tint, 180f, 180f, false, topLeft = point(4, 6),
     size = Size(16 * u, 20 * u), style = Stroke(1.8f * u))
    line(2, 16, 22, 16); line(10, 6, 10, 12); line(14, 6, 14, 12)
   }
   else -> {
    frame(3, 6, 18, 15); line(3, 11, 21, 11)
    line(12, 6, 12, 16); line(10, 16, 14, 16)
   }
  }
 }
}
