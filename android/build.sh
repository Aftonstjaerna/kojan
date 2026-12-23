#!/bin/bash
# Bygger och signerar Kojan.apk. Kräver (Ubuntu/Debian): aapt apksigner zipalign dalvik-exchange libandroid-23-java, JDK och Python 3.
set -e; cd "$(dirname "$0")"; unset _JAVA_OPTIONS JAVA_TOOL_OPTIONS
VC=$(grep -oP "VERSION = \K\d+" java/se/kojan/app/K.java); VN=$(python3 -c "import json;print(json.load(open(\"../version.json\"))[\"v\"])"); J=/usr/lib/android-sdk/platforms/android-23/android.jar; O=out; rm -rf $O; mkdir -p $O/gen $O/cls $O/stub $O/apk
echo '<manifest xmlns:android="http://schemas.android.com/apk/res/android" package="se.kojan.app"><application/></manifest>' > $O/AndroidManifest.xml
aapt package -f -m -J $O/gen -M $O/AndroidManifest.xml -S res -I $J --min-sdk-version 29 --target-sdk-version 34 -F $O/res.apk
javac -nowarn -Xlint:-options -source 8 -target 8 -encoding UTF-8 -bootclasspath $J -d $O/stub $(find stubs -name '*.java')
javac -nowarn -Xlint:-options -source 8 -target 8 -encoding UTF-8 -bootclasspath $J -cp $O/stub -d $O/cls $(find java $O/gen -name '*.java')
dalvik-exchange --dex --min-sdk-version=26 --output=$O/classes.dex $O/cls
python3 manifest.py $J $O/gen/se/kojan/app/R.java $O/apk/AndroidManifest.xml $VC $VN
(cd $O/apk && unzip -qo ../res.apk -x AndroidManifest.xml && cp ../classes.dex . && rm -f ../u.apk && zip -q -X -0 ../u.apk resources.arsc && zip -q -X -r ../u.apk . -x resources.arsc)
[ -f ../nycklar/nyckel.jks ] || { head -c 18 /dev/urandom | base64 | tr -d '/+=' > ../nycklar/nyckel.txt; keytool -genkeypair -keystore ../nycklar/nyckel.jks -alias kojan -keyalg RSA -keysize 3072 -validity 20000 -storepass "$(cat ../nycklar/nyckel.txt)" -dname "CN=Kojan" 2>/dev/null; }
zipalign -f -p 4 $O/u.apk $O/a.apk; apksigner sign --ks ../nycklar/nyckel.jks --ks-pass pass:"$(cat ../nycklar/nyckel.txt)" --min-sdk-version 29 --out $O/Kojan.apk $O/a.apk
apksigner verify --min-sdk-version 29 -v $O/Kojan.apk | head -4; mkdir -p ../server/app; cp $O/Kojan.apk ../server/app/; echo $VC > ../server/app/version.txt; ls -la ../server/app
