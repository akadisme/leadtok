plugins {
    id("com.android.application")
    id("kotlin-android")
    // Flutter 플러그인은 Android·Kotlin 플러그인 다음에 적용
    id("dev.flutter.flutter-gradle-plugin")
    id("com.google.gms.google-services")
}

android {
    namespace = "kr.leadtok.app"
    compileSdk = 36
    ndkVersion = "27.0.12077973"

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_11
        targetCompatibility = JavaVersion.VERSION_11
        isCoreLibraryDesugaringEnabled = true
    }

    kotlinOptions {
        jvmTarget = JavaVersion.VERSION_11.toString()
    }

    defaultConfig {
        applicationId = "kr.leadtok.app"
        minSdk = 23
        targetSdk = 36
        versionCode = flutter.versionCode
        versionName = flutter.versionName
        multiDexEnabled = true
    }

    // 고정 서명 키: GitHub 비밀값 LT_APP_KEYSTORE_PASSWORD 가 있으면 사용 (워크플로가 KEYSTORE_PASSWORD 로 넘겨줌)
    // (키가 매번 바뀌면 휴대폰에서 '앱이 설치되지 않음'이 나옴)
    val keystorePassword = System.getenv("KEYSTORE_PASSWORD").orEmpty()
    signingConfigs {
        create("upload") {
            storeFile = file("upload.keystore")
            storePassword = keystorePassword
            keyAlias = "upload"
            keyPassword = keystorePassword
        }
    }

    buildTypes {
        release {
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            signingConfig = if (keystorePassword.isNotEmpty()) {
                signingConfigs.getByName("upload")
            } else {
                signingConfigs.getByName("debug")
            }
        }
    }
}

flutter {
    source = "../.."
}

// 구글 플레이 요구: 결제 라이브러리 8 이상 (결제 플러그인이 7.1.1을 가져와도 앱에는 8로 넣어요)
configurations.all {
    resolutionStrategy {
        force("com.android.billingclient:billing:8.0.0")
    }
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
    implementation("androidx.core:core-ktx:1.13.1")
}
