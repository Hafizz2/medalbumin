// eslint-disable-next-line @typescript-eslint/no-require-imports
const { existsSync } = require('fs') as { existsSync: (path: string) => boolean };
import type { ConfigContext, ExpoConfig } from 'expo/config';

/*
 * Android push (FCM v1) needs Firebase's google-services.json. It is not in git: upload it once with
 *   npx eas-cli@latest env:create --name GOOGLE_SERVICES_JSON --type file --value ./google-services.json --visibility secret
 * EAS then passes its path in GOOGLE_SERVICES_JSON. A local copy works for local builds.
 */
const googleServicesFile = process.env.GOOGLE_SERVICES_JSON ?? (existsSync('./google-services.json') ? './google-services.json' : undefined);

/**
 * One codebase for Android and iOS.
 * Bundle IDs below must match what you register in App Store Connect and Google Play Console.
 */
export default ({ config }: ConfigContext): ExpoConfig => ({
  ...config,
  name: 'MedAlbumin',
  slug: 'mednexus',
  scheme: 'medalbumin',
  version: '1.1.0',
  orientation: 'portrait',
  icon: './assets/icon.png',
  userInterfaceStyle: 'automatic',
  backgroundColor: '#F3F6FA',
  // Splash screen is configured by the expo-splash-screen plugin below.
  ios: {
    bundleIdentifier: 'com.medalbumin.app',
    buildNumber: '1',
    supportsTablet: true,
    usesAppleSignIn: true,
    config: { usesNonExemptEncryption: false },
    infoPlist: {
      NSPhotoLibraryUsageDescription: 'MedAlbumin uses your photos only when you choose a profile picture or a student ID photo.',
      NSCameraUsageDescription: 'MedAlbumin uses the camera only when you take a photo of your student ID.',
      ITSAppUsesNonExemptEncryption: false,
    },
    privacyManifests: {
      NSPrivacyAccessedAPITypes: [
        { NSPrivacyAccessedAPIType: 'NSPrivacyAccessedAPICategoryUserDefaults', NSPrivacyAccessedAPITypeReasons: ['CA92.1'] },
        { NSPrivacyAccessedAPIType: 'NSPrivacyAccessedAPICategoryFileTimestamp', NSPrivacyAccessedAPITypeReasons: ['C617.1'] },
      ],
    },
  },
  android: {
    package: 'com.medalbumin.app',
    ...(googleServicesFile ? { googleServicesFile } : {}),
    adaptiveIcon: {
      foregroundImage: './assets/adaptive-icon.png',
      backgroundColor: '#FFFFFF',
    },
    // Only what the app needs; Play Console's data-safety form follows from this list.
    permissions: ['android.permission.INTERNET', 'android.permission.ACCESS_NETWORK_STATE', 'android.permission.POST_NOTIFICATIONS', 'android.permission.VIBRATE'],
    // expo-screen-capture lists READ_MEDIA_IMAGES and DETECT_SCREEN_CAPTURE for its screenshot listener; we only
    // block capture (FLAG_SECURE), which needs no permission.
    blockedPermissions: ['android.permission.RECORD_AUDIO', 'android.permission.READ_EXTERNAL_STORAGE', 'android.permission.WRITE_EXTERNAL_STORAGE', 'android.permission.READ_MEDIA_IMAGES', 'android.permission.DETECT_SCREEN_CAPTURE'],
  },
  plugins: [
    // Smaller Android download: R8 strips unused code and unused resources from release builds.
    // Expo modules ship their own keep rules; test every release on a `preview` build before submitting.
    [
      'expo-build-properties',
      { android: { enableMinifyInReleaseBuilds: true, enableShrinkResourcesInReleaseBuilds: true } },
    ],
    'expo-router',
    'expo-font',
    'expo-secure-store',
    'expo-localization',
    'expo-apple-authentication',
    'expo-video',
    [
      'expo-notifications',
      // Android status-bar icon: white on transparent, 96×96.
      { icon: './assets/notification-icon.png', color: '#017F8E' },
    ],
    [
      'expo-image-picker',
      {
        photosPermission: 'MedAlbumin uses your photos only when you choose a profile picture or a student ID photo.',
        cameraPermission: 'MedAlbumin uses the camera only when you take a photo of your student ID.',
        microphonePermission: false,
      },
    ],
    [
      'expo-splash-screen',
      { image: './assets/splash-icon.png', imageWidth: 160, backgroundColor: '#062A5E' },
    ],
    // Home screen widget (streak, today's goal, exam countdown) on iOS and Android. Needs a development or store build — not Expo Go.
    // Its App Group (group.com.medalbumin.app) is registered by EAS when it builds iOS.
    [
      'expo-widgets',
      {
        groupIdentifier: 'group.com.medalbumin.app',
        // Android widgets are still marked experimental in expo-widgets, so they are opt-in.
        enableAndroid: true,
        widgets: [
          {
            name: 'StreakWidget',
            displayName: 'MedAlbumin streak',
            description: 'Your streak, today’s goal and exam countdown. Tap ⇄ to switch.',
            ios: {
              supportedFamilies: ['systemSmall', 'systemMedium', 'systemLarge', 'accessoryCircular', 'accessoryRectangular', 'accessoryInline'],
              initialLayout: './src/widgets/StreakWidget.ios.tsx',
            },
            android: {
              // Default drop size is 4×2; it can shrink to a 2×1 strip or grow to fill the screen,
              // and the layout adapts to the exact size (see src/widgets/StreakWidget.android.tsx).
              minWidth: 110,
              minHeight: 50,
              targetCellWidth: 4,
              targetCellHeight: 2,
              resizeMode: 'both',
              initialLayout: './src/widgets/StreakWidget.android.tsx',
            },
          },
        ],
      },
    ],
  ],
  experiments: { typedRoutes: true },
  extra: {
    apiUrl: process.env.EXPO_PUBLIC_API_URL,
    eas: {
      projectId: '22bce7c8-060a-4083-a707-b7ae5d34b36f',
    },
  },
});
